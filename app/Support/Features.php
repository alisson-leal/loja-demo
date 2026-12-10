<?php

namespace App\Support;

use App\Services\FeatureSettingsService;
use Illuminate\Support\Str;

/**
 * Módulos opcionais. Um módulo está ligado quando:
 * 1. foi contratado: não está em LOJA_RECURSOS_DESLIGADOS (lista no .env, só a DevZero1 altera);
 * 2. o segmento da loja permite (mercearia não tem condicional nem garantia);
 * 3. o Administrador não o desligou na tela de módulos (FeatureSettingsService).
 *
 * Desligado, o módulo nega as suas permissões para todos, inclusive o Administrador:
 * some do menu, das telas e dos perfis de acesso, e as rotas respondem 403.
 */
final class Features
{
    /** @return array<string, array{label: string, description: string, permissions: list<string>}> */
    public static function catalog(): array
    {
        return config('loja.features', []);
    }

    public static function enabled(string $feature): bool
    {
        if (! array_key_exists($feature, self::catalog())) {
            return true;
        }

        return self::contracted($feature)
            && self::allowedBySegment($feature)
            && app(FeatureSettingsService::class)->chosen($feature);
    }

    /** O plano da instalação inclui o módulo (não está em LOJA_RECURSOS_DESLIGADOS). */
    public static function contracted(string $feature): bool
    {
        return ! in_array($feature, self::disabledByConfig(), true);
    }

    public static function allowedBySegment(string $feature): bool
    {
        return match ($feature) {
            'condicional' => StoreSegment::consignmentEnabled(),
            'garantia' => StoreSegment::warrantyEnabled(),
            default => true,
        };
    }

    /** @return list<string> */
    public static function disabled(): array
    {
        return array_values(array_filter(array_keys(self::catalog()), fn (string $feature) => ! self::enabled($feature)));
    }

    /** A permissão pertence a um módulo desligado. */
    public static function blocks(string $ability): bool
    {
        foreach (self::disabled() as $feature) {
            foreach (self::catalog()[$feature]['permissions'] as $pattern) {
                if (Str::is($pattern, $ability)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function disabledByConfig(): array
    {
        $value = config('loja.disabled_features', []);
        $list = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map(fn ($item) => Str::lower(trim((string) $item)), $list)));
    }
}
