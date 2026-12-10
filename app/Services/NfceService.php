<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\FiscalDocument;
use App\Models\Sale;
use App\Models\Store;
use App\Models\StoreFiscalSetting;
use App\Models\User;
use App\Services\Fiscal\GatewayResult;
use App\Services\Fiscal\GatewayUnavailable;
use App\Services\Fiscal\NfceBuilder;
use App\Services\Fiscal\NfceGateway;
use App\Support\Features;
use App\Support\Fiscal\AccessKey;
use App\Support\Fiscal\Cnpj;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Emissão da NFC-e das vendas. A venda nunca depende da nota: ela é gravada
 * primeiro e a nota é emitida depois, fora da transação da venda. Se a nota
 * não for autorizada, fica pendente para emitir de novo pela tela da venda.
 *
 * O número da nota só é reservado quando ela vai para a Secretaria da Fazenda,
 * e a nota "em processamento" é sempre consultada antes de ser reenviada.
 */
class NfceService
{
    /** Tamanho mínimo da justificativa exigido pela Secretaria da Fazenda. */
    public const MIN_REASON = 15;

    public function __construct(
        private readonly NfceGateway $gateway,
        private readonly NfceBuilder $builder,
        private readonly AuditLogger $audit,
    ) {}

    public function gateway(): NfceGateway
    {
        return $this->gateway;
    }

    /** A loja emite NFC-e nas vendas? Nunca com o módulo fiscal desligado. */
    public function enabledFor(?int $storeId): bool
    {
        return Features::enabled('fiscal')
            && $storeId !== null
            && StoreFiscalSetting::where('store_id', $storeId)->where('nfce_enabled', true)->exists();
    }

    /** Liga ou desliga a emissão nas vendas da loja. Para ligar, a loja precisa estar pronta. */
    public function setEnabled(Store $store, bool $enabled, User $actor): void
    {
        $settings = $store->fiscalSettings()->firstOrNew([]);

        if ($enabled) {
            $problems = [];
            $missing = $settings->exists ? $settings->missingCompanyFields() : ['todos os dados'];

            if ($missing !== []) {
                $problems[] = 'faltam dados da empresa ('.implode(', ', $missing).')';
            }

            if (! $settings->hasCsc()) {
                $problems[] = 'falta o CSC';
            }

            if ($this->gateway->requiresCertificate() && (! $settings->hasCertificate() || $settings->certificateExpired())) {
                $problems[] = 'falta um certificado digital válido';
            }

            if ($settings->isProduction() && ! $this->gateway->supportsProduction()) {
                $problems[] = "o emissor {$this->gateway->label()} não emite em produção";
            }

            if ($problems !== []) {
                throw new BusinessRuleException('Não é possível ligar a NFC-e nesta loja: '.implode('; ', $problems).'.');
            }
        }

        if ($settings->exists && $settings->nfce_enabled === $enabled) {
            return;
        }

        $settings->forceFill(['nfce_enabled' => $enabled])->save();

        $this->audit->record($enabled ? 'fiscal.nfce_enabled' : 'fiscal.nfce_disabled',
            ($enabled ? 'Emissão de NFC-e ligada' : 'Emissão de NFC-e desligada')." na loja {$store->name}.", $store,
            ['emissor' => $this->gateway->label(), 'ambiente' => $settings->environmentLabel()]);
    }

    /**
     * Emite (ou emite de novo) a NFC-e da venda. Não lança exceção por recusa da
     * nota: devolve o documento com a situação e a mensagem para a tela.
     *
     * @param  string|null  $recipient  CPF ou CNPJ do consumidor (CPF na nota), opcional.
     *
     * @throws BusinessRuleException quando a venda não pode ter nota.
     */
    public function emitForSale(Sale $sale, ?User $actor, ?string $recipient = null): FiscalDocument
    {
        // Relida do banco: a venda recém-criada não traz a situação, que vem do valor padrão da coluna.
        $sale = Sale::findOrFail($sale->id);

        if (! $sale->isCompleted()) {
            throw new BusinessRuleException('Venda cancelada não tem NFC-e.');
        }

        $settings = StoreFiscalSetting::where('store_id', $sale->store_id)->first();

        if (! $settings?->nfce_enabled) {
            throw new BusinessRuleException('A emissão de NFC-e não está ligada nesta loja.');
        }

        $recipient = self::normalizeRecipient($recipient);
        $document = $this->documentFor($sale, $settings, $actor, $recipient);

        if (! $document->isOpen()) {
            return $document;
        }

        if ($document->status === FiscalDocument::PROCESSING && $this->resolveProcessing($document, $settings)) {
            return $document;
        }

        try {
            $payload = $this->builder->build($sale, $settings, $document->recipient_document);
        } catch (BusinessRuleException $exception) {
            $document->forceFill(['status' => $document->number ? FiscalDocument::REJECTED : FiscalDocument::PENDING,
                'error_code' => null, 'error_message' => mb_substr($exception->getMessage(), 0, 500)])->save();

            return $document;
        }

        $this->reserveNumber($document, $settings);
        $issuedAt = now();
        $previous = $document->payload['identificacao'] ?? [];
        $payload['identificacao'] = [
            'serie' => $document->series,
            'nNF' => $document->number,
            'dhEmi' => $issuedAt->toIso8601String(),
            'cNF' => $previous['cNF'] ?? AccessKey::randomCode($document->number),
            'tpEmis' => 1,
        ];

        // Grava "em processamento" antes de enviar: se o servidor cair no meio, a nota é consultada depois.
        $document->forceFill([
            'status' => FiscalDocument::PROCESSING,
            'issued_at' => $issuedAt,
            'payload' => $payload,
            'attempts' => $document->attempts + 1,
            'driver' => $this->gateway->name(),
        ])->save();

        try {
            $result = $this->gateway->authorize($settings, $payload);
        } catch (GatewayUnavailable $exception) {
            $document->forceFill([
                'status' => $exception->maybeReceived ? FiscalDocument::PROCESSING : FiscalDocument::PENDING,
                'error_code' => null,
                'error_message' => 'Sem resposta do serviço de emissão: '.mb_substr($exception->getMessage(), 0, 400),
            ])->save();

            return $document;
        } catch (Throwable $exception) {
            report($exception);
            $document->forceFill(['status' => FiscalDocument::PROCESSING, 'error_message' => 'Erro inesperado ao enviar a nota. Tente de novo em instantes.'])->save();

            return $document;
        }

        $this->apply($document, $result);

        return $document;
    }

    /** Cancela a NFC-e autorizada, dentro do prazo do estado. Chamado pelo cancelamento da venda. */
    public function cancel(FiscalDocument $document, string $reason, User $actor): void
    {
        $reason = trim($reason);

        if (! $document->isAuthorized()) {
            throw new BusinessRuleException('Só é possível cancelar NFC-e autorizada.');
        }

        if ($document->cancelMinutesLeft() <= 0) {
            throw new BusinessRuleException('A NFC-e foi autorizada há mais de '.config('loja.fiscal.nfce_cancel_minutes').' minutos e não pode mais ser cancelada. Registre uma devolução e fale com o contador.');
        }

        if (mb_strlen($reason) < self::MIN_REASON) {
            throw new BusinessRuleException('Para cancelar a NFC-e, o motivo precisa ter pelo menos '.self::MIN_REASON.' caracteres.');
        }

        $settings = StoreFiscalSetting::where('store_id', $document->store_id)->firstOrFail();

        try {
            $result = $this->gateway->cancel($settings, $document, mb_substr($reason, 0, 255));
        } catch (GatewayUnavailable $exception) {
            throw new BusinessRuleException('O serviço de emissão não respondeu e a NFC-e continua válida. Tente cancelar de novo em instantes.');
        }

        if (! $result->is(GatewayResult::CANCELLED)) {
            throw new BusinessRuleException('A Secretaria da Fazenda não aceitou o cancelamento: '.($result->code ? "{$result->code} - " : '').$result->message);
        }

        $document->forceFill([
            'status' => FiscalDocument::CANCELLED,
            'cancel_protocol' => $result->protocol,
            'cancel_reason' => mb_substr($reason, 0, 255),
            'cancelled_at' => $result->at ?? now(),
        ])->save();

        $this->audit->record('fiscal.nfce_cancelled', "NFC-e {$document->formattedNumber()} cancelada: {$reason}.", $document, [
            'venda' => $document->sale_id,
            'protocolo' => $result->protocol,
        ]);
    }

    /** A venda foi cancelada antes de a nota ser autorizada. Chamado dentro da transação do cancelamento. */
    public function discardForSale(Sale $sale): void
    {
        $document = FiscalDocument::where('sale_id', $sale->id)->lockForUpdate()->first();

        if (! $document) {
            return;
        }

        if ($document->isAuthorized()) {
            throw new BusinessRuleException('Cancele a NFC-e antes de cancelar a venda.');
        }

        if ($document->status === FiscalDocument::PROCESSING) {
            throw new BusinessRuleException('A NFC-e desta venda está em processamento. Emita de novo para saber a situação e depois cancele.');
        }

        if ($document->isOpen()) {
            $document->forceFill(['status' => FiscalDocument::DISCARDED])->save();
        }
    }

    /** Inutiliza o número reservado de uma nota descartada. */
    public function voidNumber(FiscalDocument $document, string $reason, User $actor): void
    {
        $reason = trim($reason);

        if (! $document->needsVoiding()) {
            throw new BusinessRuleException('Esta nota não tem número a inutilizar.');
        }

        if (mb_strlen($reason) < self::MIN_REASON) {
            throw new BusinessRuleException('A justificativa precisa ter pelo menos '.self::MIN_REASON.' caracteres.');
        }

        $settings = StoreFiscalSetting::where('store_id', $document->store_id)->firstOrFail();

        try {
            $result = $this->gateway->voidNumbers($settings, $document->series, $document->number, $document->number, mb_substr($reason, 0, 255));
        } catch (GatewayUnavailable) {
            throw new BusinessRuleException('O serviço de emissão não respondeu. Tente de novo em instantes.');
        }

        if (! $result->is(GatewayResult::VOIDED)) {
            throw new BusinessRuleException('A Secretaria da Fazenda não aceitou a inutilização: '.($result->code ? "{$result->code} - " : '').$result->message);
        }

        $document->forceFill([
            'status' => FiscalDocument::VOIDED,
            'void_protocol' => $result->protocol,
            'voided_at' => $result->at ?? now(),
        ])->save();

        $this->audit->record('fiscal.nfce_voided', "Número {$document->formattedNumber()} da série {$document->series} da NFC-e inutilizado: {$reason}.", $document, [
            'protocolo' => $result->protocol,
        ]);
    }

    /** CPF (11 dígitos) ou CNPJ (14 posições) sem pontuação; vazio vira null. */
    public static function normalizeRecipient(?string $value): ?string
    {
        $value = strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) $value));

        return $value === '' ? null : $value;
    }

    /** Confere o CPF ou CNPJ informado para a nota. */
    public static function validRecipient(?string $value): bool
    {
        $value = self::normalizeRecipient($value);

        if ($value === null) {
            return true;
        }

        if (strlen($value) === 14) {
            return Cnpj::isValid($value);
        }

        if (! preg_match('/^\d{11}$/', $value) || preg_match('/^(\d)\1{10}$/', $value)) {
            return false;
        }

        foreach ([9, 10] as $length) {
            $sum = 0;

            for ($i = 0; $i < $length; $i++) {
                $sum += (int) $value[$i] * ($length + 1 - $i);
            }

            if ((int) $value[$length] !== (10 * $sum) % 11 % 10) {
                return false;
            }
        }

        return true;
    }

    private function documentFor(Sale $sale, StoreFiscalSetting $settings, ?User $actor, ?string $recipient): FiscalDocument
    {
        if ($recipient !== null && ! self::validRecipient($recipient)) {
            throw new BusinessRuleException('CPF ou CNPJ do consumidor inválido.');
        }

        return DB::transaction(function () use ($sale, $settings, $actor, $recipient) {
            $document = FiscalDocument::where('sale_id', $sale->id)->lockForUpdate()->first();

            if (! $document) {
                return FiscalDocument::create([
                    'store_id' => $sale->store_id,
                    'sale_id' => $sale->id,
                    'user_id' => $actor?->id,
                    'environment' => $settings->environment,
                    'driver' => $this->gateway->name(),
                    'status' => FiscalDocument::PENDING,
                    'series' => $settings->nfce_series,
                    'recipient_document' => $recipient,
                    'total_cents' => Money::toCents($sale->total),
                ]);
            }

            // O CPF na nota ainda pode ser informado enquanto ela não foi autorizada.
            if ($recipient !== null && $document->isOpen() && $document->recipient_document !== $recipient) {
                $document->forceFill(['recipient_document' => $recipient])->save();
            }

            return $document;
        });
    }

    /** Consulta a nota em processamento. Devolve true se a situação ficou resolvida. */
    private function resolveProcessing(FiscalDocument $document, StoreFiscalSetting $settings): bool
    {
        if ($document->number === null) {
            return false;
        }

        try {
            $result = $this->gateway->consult($settings, $document);
        } catch (GatewayUnavailable $exception) {
            $document->forceFill(['error_message' => 'Sem resposta do serviço de emissão: '.mb_substr($exception->getMessage(), 0, 400)])->save();

            return true;
        }

        if ($result->is(GatewayResult::NOT_FOUND)) {
            return false;
        }

        $this->apply($document, $result);

        return true;
    }

    /** Reserva o próximo número livre da série, travando a numeração da loja. */
    private function reserveNumber(FiscalDocument $document, StoreFiscalSetting $settings): void
    {
        if ($document->number !== null) {
            return;
        }

        DB::transaction(function () use ($document, $settings) {
            $locked = StoreFiscalSetting::whereKey($settings->id)->lockForUpdate()->firstOrFail();
            $number = max(1, $locked->nfce_next_number);
            $used = fn (int $candidate) => FiscalDocument::where('store_id', $document->store_id)
                ->where('environment', $document->environment)
                ->where('series', $locked->nfce_series)
                ->where('number', $candidate)
                ->exists();

            while ($used($number)) {
                $number++;
            }

            $locked->forceFill(['nfce_next_number' => $number + 1])->save();
            $document->forceFill(['series' => $locked->nfce_series, 'number' => $number])->save();
            $settings->nfce_next_number = $number + 1;
        });
    }

    private function apply(FiscalDocument $document, GatewayResult $result): void
    {
        $sale = "venda #{$document->sale?->number()}";

        if ($result->is(GatewayResult::AUTHORIZED)) {
            $document->forceFill([
                'status' => FiscalDocument::AUTHORIZED,
                'access_key' => $result->accessKey,
                'protocol' => $result->protocol,
                'authorized_at' => $result->at ?? now(),
                'qr_code_url' => $result->qrCodeUrl,
                'consult_url' => $result->consultUrl,
                'xml' => $result->xml,
                'error_code' => null,
                'error_message' => null,
            ])->save();

            $this->audit->record('fiscal.nfce_authorized', "NFC-e {$document->formattedNumber()} autorizada ({$sale}).", $document, [
                'protocolo' => $result->protocol,
                'ambiente' => $document->isHomologation() ? 'homologação' : 'produção',
            ]);

            return;
        }

        if ($result->is(GatewayResult::REJECTED)) {
            $document->forceFill([
                'status' => FiscalDocument::REJECTED,
                'error_code' => mb_substr((string) $result->code, 0, 10) ?: null,
                'error_message' => mb_substr((string) $result->message, 0, 500),
            ])->save();

            $this->audit->record('fiscal.nfce_rejected', "NFC-e {$document->formattedNumber()} rejeitada ({$sale}): {$result->code} - {$result->message}", $document);

            return;
        }

        $document->forceFill(['status' => FiscalDocument::PROCESSING, 'error_message' => $result->message])->save();
    }
}
