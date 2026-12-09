<?php

namespace App\Support\Fiscal;

/** Formatação de CPF e CNPJ para exibição. */
final class Masks
{
    /**
     * CPF "123.456.789-09" ou CNPJ formatado. Com $partial, o CPF aparece só com os
     * dígitos do meio ("***.456.789-**"), como pede a LGPD fora do documento fiscal.
     */
    public static function document(?string $value, bool $partial = true): string
    {
        $value = (string) $value;

        if (strlen($value) === 14) {
            return Cnpj::format($value);
        }

        if (! preg_match('/^\d{11}$/', $value)) {
            return $value;
        }

        return $partial
            ? '***.'.substr($value, 3, 3).'.'.substr($value, 6, 3).'-**'
            : substr($value, 0, 3).'.'.substr($value, 3, 3).'.'.substr($value, 6, 3).'-'.substr($value, 9);
    }
}
