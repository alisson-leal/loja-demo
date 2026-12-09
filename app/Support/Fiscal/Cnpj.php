<?php

namespace App\Support\Fiscal;

/**
 * CNPJ numérico ou alfanumérico (Receita Federal, a partir de julho de 2026):
 * 12 posições de letras maiúsculas ou números e 2 dígitos verificadores numéricos.
 * No cálculo, cada caractere vale o seu código ASCII menos 48 (0-9 = 0-9, A = 17...).
 */
final class Cnpj
{
    /** Tira pontuação e espaços e passa para maiúsculas. */
    public static function normalize(?string $value): string
    {
        return strtoupper((string) preg_replace('/[^0-9A-Za-z]/', '', (string) $value));
    }

    public static function isValid(?string $value): bool
    {
        $cnpj = self::normalize($value);

        if (! preg_match('/^[0-9A-Z]{12}[0-9]{2}$/', $cnpj) || preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }

        $base = substr($cnpj, 0, 12);
        $first = self::digit($base);

        return substr($cnpj, 12) === $first.self::digit($base.$first);
    }

    /** 12ABC34501DE35 → 12.ABC.345/01DE-35 */
    public static function format(?string $value): string
    {
        $cnpj = self::normalize($value);

        if (strlen($cnpj) !== 14) {
            return (string) $value;
        }

        return substr($cnpj, 0, 2).'.'.substr($cnpj, 2, 3).'.'.substr($cnpj, 5, 3).'/'.substr($cnpj, 8, 4).'-'.substr($cnpj, 12, 2);
    }

    /** Raiz (8 primeiras posições): a mesma para a matriz e as filiais. */
    public static function root(?string $value): string
    {
        return substr(self::normalize($value), 0, 8);
    }

    private static function digit(string $chars): string
    {
        $weight = strlen($chars) - 7;
        $sum = 0;

        foreach (str_split($chars) as $char) {
            $sum += (ord($char) - 48) * $weight;
            $weight = $weight === 2 ? 9 : $weight - 1;
        }

        $rest = $sum % 11;

        return (string) ($rest < 2 ? 0 : 11 - $rest);
    }
}
