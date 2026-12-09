<?php

namespace App\Services\Fiscal;

use App\Models\FiscalDocument;
use App\Models\StoreFiscalSetting;

/**
 * Serviço que transmite a NFC-e à Secretaria da Fazenda (diretamente ou por uma
 * API contratada). Cada serviço novo implementa esta interface e é escolhido em
 * config('loja.fiscal.nfce_driver'); o resto do sistema não muda.
 *
 * Falha de comunicação lança GatewayUnavailable: se a nota já pode ter chegado,
 * ela fica "em processamento" e é consultada antes de nova tentativa.
 */
interface NfceGateway
{
    /** Identificador gravado em cada nota (ex.: "simulador"). */
    public function name(): string;

    /** Nome exibido na tela. */
    public function label(): string;

    /** O serviço assina a nota com o certificado A1 enviado ao sistema? */
    public function requiresCertificate(): bool;

    /** Aceita emitir em produção (nota com valor fiscal)? */
    public function supportsProduction(): bool;

    /** @param  array<string, mixed>  $payload  Montado pelo NfceBuilder. */
    public function authorize(StoreFiscalSetting $settings, array $payload): GatewayResult;

    /** Situação de uma nota já enviada (para notas "em processamento"). */
    public function consult(StoreFiscalSetting $settings, FiscalDocument $document): GatewayResult;

    public function cancel(StoreFiscalSetting $settings, FiscalDocument $document, string $reason): GatewayResult;

    /** Inutiliza números reservados e não usados. */
    public function voidNumbers(StoreFiscalSetting $settings, int $series, int $from, int $to, string $reason): GatewayResult;
}
