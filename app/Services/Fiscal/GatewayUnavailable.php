<?php

namespace App\Services\Fiscal;

use RuntimeException;
use Throwable;

/**
 * O serviço de emissão não respondeu. $maybeReceived indica se a nota pode ter
 * chegado (ex.: tempo esgotado depois do envio): nesse caso ela é consultada
 * antes de ser enviada de novo, para não gerar nota em duplicidade.
 */
class GatewayUnavailable extends RuntimeException
{
    public function __construct(string $message, public readonly bool $maybeReceived = false, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
