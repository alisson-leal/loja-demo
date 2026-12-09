<?php

namespace App\Support\Fiscal;

/**
 * Código de barras GTIN (EAN-8, UPC-12, EAN-13, GTIN-14). Códigos de uso interno
 * da loja (prefixo 2) não são GTIN: na nota vão como "SEM GTIN".
 */
final class Gtin
{
    public const NONE = 'SEM GTIN';

    public static function isValid(?string $code): bool
    {
        $code = (string) $code;

        if (! preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/', $code) || preg_match('/^0+$/', $code)) {
            return false;
        }

        $padded = str_pad($code, 14, '0', STR_PAD_LEFT);

        // Prefixo 2 (EAN-8, UPC-12 e EAN-13): numeração interna da loja, sem registro GS1.
        $first = strlen($code) === 14 ? $code[1] : $code[0];

        if ($first === '2') {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 13; $i++) {
            $sum += (int) $padded[$i] * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) $padded[13];
    }

    /** O código para a nota: o próprio GTIN, se válido, ou "SEM GTIN". */
    public static function forInvoice(?string $code): string
    {
        return self::isValid($code) ? (string) $code : self::NONE;
    }
}
