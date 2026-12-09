<?php

namespace App\Services\Fiscal;

use Carbon\CarbonInterface;

/** Resposta do serviço de emissão, já traduzida para o formato do sistema. */
final class GatewayResult
{
    public const AUTHORIZED = 'authorized';

    public const REJECTED = 'rejected';

    public const PROCESSING = 'processing';

    public const NOT_FOUND = 'not_found';

    public const CANCELLED = 'cancelled';

    public const VOIDED = 'voided';

    public function __construct(
        public readonly string $status,
        public readonly ?string $accessKey = null,
        public readonly ?string $protocol = null,
        public readonly ?CarbonInterface $at = null,
        public readonly ?string $code = null,
        public readonly ?string $message = null,
        public readonly ?string $qrCodeUrl = null,
        public readonly ?string $consultUrl = null,
        public readonly ?string $xml = null,
    ) {}

    public static function rejected(string $code, string $message, ?string $accessKey = null): self
    {
        return new self(self::REJECTED, accessKey: $accessKey, code: $code, message: $message);
    }

    public function is(string $status): bool
    {
        return $this->status === $status;
    }
}
