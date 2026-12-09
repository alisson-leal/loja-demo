<?php

namespace App\Services\Fiscal;

use App\Models\FiscalDocument;
use App\Models\StoreFiscalSetting;
use App\Support\Fiscal\AccessKey;
use App\Support\Fiscal\FiscalCodes;
use Illuminate\Support\Carbon;

/**
 * Emissor simulado: confere a nota como a Secretaria da Fazenda conferiria as
 * regras mais comuns e devolve uma autorização fictícia, sem valor fiscal.
 * Serve para treinar a equipe e demonstrar o sistema antes de contratar o
 * serviço de emissão. Nunca emite em produção.
 */
class SimulatedGateway implements NfceGateway
{
    public const NAME = 'simulador';

    /** Endereço fictício do QR Code (domínio reservado, não existe na internet). */
    public const CONSULT_URL = 'https://nfce.simulador.invalid/consulta';

    public function name(): string
    {
        return self::NAME;
    }

    public function label(): string
    {
        return 'Simulador (sem valor fiscal)';
    }

    public function requiresCertificate(): bool
    {
        return false;
    }

    public function supportsProduction(): bool
    {
        return false;
    }

    public function authorize(StoreFiscalSetting $settings, array $payload): GatewayResult
    {
        $id = $payload['identificacao'];
        $issuedAt = Carbon::parse($id['dhEmi']);
        $key = AccessKey::make($settings->state, $issuedAt, $settings->cnpj, 65, $id['serie'], $id['nNF'], $id['tpEmis'], $id['cNF']);

        if ($payload['ambiente'] !== 2) {
            return GatewayResult::rejected('252', 'Ambiente informado diverge do ambiente de recebimento (o simulador só aceita homologação).', $key);
        }

        if ($rejection = $this->firstRejection($payload)) {
            return GatewayResult::rejected($rejection[0], $rejection[1], $key);
        }

        $now = now();

        return new GatewayResult(
            GatewayResult::AUTHORIZED,
            accessKey: $key,
            protocol: $this->protocol($settings),
            at: $now,
            code: '100',
            message: 'Autorizado o uso da NF-e (simulação)',
            qrCodeUrl: $this->qrCode($settings, $key),
            consultUrl: self::CONSULT_URL,
        );
    }

    public function consult(StoreFiscalSetting $settings, FiscalDocument $document): GatewayResult
    {
        // O simulador não guarda notas: uma nota "em processamento" pode ser enviada de novo.
        return new GatewayResult(GatewayResult::NOT_FOUND, message: 'Nota não encontrada no simulador.');
    }

    public function cancel(StoreFiscalSetting $settings, FiscalDocument $document, string $reason): GatewayResult
    {
        return new GatewayResult(GatewayResult::CANCELLED, accessKey: $document->access_key,
            protocol: $this->protocol($settings), at: now(),
            code: '135', message: 'Evento registrado e vinculado a NF-e (simulação)');
    }

    public function voidNumbers(StoreFiscalSetting $settings, int $series, int $from, int $to, string $reason): GatewayResult
    {
        return new GatewayResult(GatewayResult::VOIDED,
            protocol: $this->protocol($settings), at: now(),
            code: '102', message: 'Inutilização de número homologado (simulação)');
    }

    /**
     * Regras de rejeição mais comuns da NFC-e.
     *
     * @return array{0: string, 1: string}|null
     */
    private function firstRejection(array $payload): ?array
    {
        $items = $payload['itens'];

        if ($items === [] || count($items) > 990) {
            return ['225', 'Falha no Schema XML: a nota precisa ter de 1 a 990 itens.'];
        }

        foreach ($items as $item) {
            if (! FiscalCodes::isNcm($item['NCM'])) {
                return ['778', "Informado NCM inexistente no item {$item['nItem']}."];
            }

            if (! FiscalCodes::isCfop($item['CFOP'])) {
                return ['368', "CFOP de operação não permitida na NFC-e no item {$item['nItem']}."];
            }

            if ($item['vProd_cents'] <= 0 || $item['vDesc_cents'] > $item['vProd_cents']) {
                return ['629', "Valor do produto ou do desconto inválido no item {$item['nItem']}."];
            }
        }

        $totals = $payload['totais'];

        if ($totals['vNF_cents'] !== $totals['vProd_cents'] - $totals['vDesc_cents']) {
            return ['610', 'Total da NF difere do somatório dos valores que compõem o valor total.'];
        }

        $paid = array_sum(array_column($payload['pagamentos'], 'vPag_cents'));

        if ($paid - $payload['vTroco_cents'] !== $totals['vNF_cents'] && ! ($totals['vNF_cents'] === 0 && $payload['pagamentos'][0]['tPag'] === '90')) {
            return ['869', 'Valor do troco incorreto: pagamentos menos troco diferente do total da nota.'];
        }

        return null;
    }

    /** Protocolo de 15 dígitos no formato da Secretaria da Fazenda: tipo, UF, ano e sequência. */
    private function protocol(StoreFiscalSetting $settings): string
    {
        return '3'.FiscalCodes::STATES[$settings->state].now()->format('y').str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
    }

    /** QR Code da NFC-e (versão 2, emissão normal): chave|versão|ambiente|id do CSC|hash. */
    private function qrCode(StoreFiscalSetting $settings, string $key): string
    {
        $data = "{$key}|2|2|".((int) $settings->csc_id);
        $hash = strtoupper(sha1($data.$settings->csc_token));

        return self::CONSULT_URL.'?p='.$data.'|'.$hash;
    }
}
