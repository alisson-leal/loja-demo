<?php

namespace App\Support\Fiscal;

use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Chave de acesso da NF-e/NFC-e (44 posições): UF, ano e mês, CNPJ do emitente,
 * modelo, série, número, tipo de emissão, código numérico e dígito verificador
 * (módulo 11). Com o CNPJ alfanumérico, cada caractere vale o código ASCII menos 48.
 */
final class AccessKey
{
    public static function make(string $state, CarbonInterface $issuedAt, string $cnpj, int $model, int $series, int $number, int $emission, int $code): string
    {
        $uf = FiscalCodes::STATES[$state] ?? throw new InvalidArgumentException("UF inválida: {$state}");
        $cnpj = Cnpj::normalize($cnpj);

        if (strlen($cnpj) !== 14 || $series < 0 || $series > 999 || $number < 1 || $number > 999999999 || $code < 0 || $code > 99999999) {
            throw new InvalidArgumentException('Dados inválidos para a chave de acesso.');
        }

        $base = $uf.$issuedAt->format('ym').$cnpj
            .str_pad((string) $model, 2, '0', STR_PAD_LEFT)
            .str_pad((string) $series, 3, '0', STR_PAD_LEFT)
            .str_pad((string) $number, 9, '0', STR_PAD_LEFT)
            .$emission
            .str_pad((string) $code, 8, '0', STR_PAD_LEFT);

        return $base.self::digit($base);
    }

    public static function isValid(?string $key): bool
    {
        $key = strtoupper((string) $key);

        return (bool) preg_match('/^\d{6}[0-9A-Z]{12}\d{2}\d{2}\d{3}\d{9}\d\d{8}\d$/', $key)
            && (string) self::digit(substr($key, 0, 43)) === $key[43];
    }

    /** Dígito verificador: pesos de 2 a 9, da direita para a esquerda. */
    public static function digit(string $base): int
    {
        $sum = 0;
        $weight = 2;

        for ($i = strlen($base) - 1; $i >= 0; $i--) {
            $sum += (ord($base[$i]) - 48) * $weight;
            $weight = $weight === 9 ? 2 : $weight + 1;
        }

        $rest = $sum % 11;

        return $rest < 2 ? 0 : 11 - $rest;
    }

    /** Em grupos de 4, como sai no DANFE. */
    public static function format(?string $key): string
    {
        return trim(chunk_split((string) $key, 4, ' '));
    }

    /** Código numérico aleatório (cNF), que não pode ser igual ao número da nota. */
    public static function randomCode(int $number): int
    {
        do {
            $code = random_int(10000000, 99999999);
        } while ($code === $number);

        return $code;
    }
}
