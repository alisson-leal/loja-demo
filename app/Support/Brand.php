<?php

namespace App\Support;

/**
 * Identidade visual da instalação (LOJA_MARCA): folha de estilo, logos e favicon.
 * As marcas ficam em config loja.brands; uma marca desconhecida usa a DevZero1.
 */
final class Brand
{
    public const DEFAULT = 'devzero1';

    public static function key(): string
    {
        $key = (string) config('loja.brand');

        return array_key_exists($key, config('loja.brands', [])) ? $key : self::DEFAULT;
    }

    /** @return array<string, mixed> */
    public static function current(): array
    {
        return config('loja.brands')[self::key()];
    }

    public static function get(string $item): mixed
    {
        return self::current()[$item] ?? null;
    }
}
