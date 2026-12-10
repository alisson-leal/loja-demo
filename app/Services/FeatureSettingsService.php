<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Consignment;
use App\Models\FeatureSetting;
use App\Models\Receivable;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\User;
use App\Support\Features;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Módulos ligados ou desligados pelo Administrador, entre os contratados
 * (LOJA_RECURSOS_DESLIGADOS) e os que o segmento permite. Instância por
 * requisição: lê do cache uma vez e guarda o resultado.
 */
class FeatureSettingsService
{
    private const CACHE_KEY = 'feature-settings';

    /** @var array<string, bool>|null */
    private ?array $states = null;

    public function __construct(private readonly AuditLogger $audit) {}

    /** Escolha gravada; sem escolha, o módulo fica ligado. */
    public function chosen(string $feature): bool
    {
        return $this->states()[$feature] ?? true;
    }

    /** @return array<string, bool> */
    private function states(): array
    {
        if ($this->states !== null) {
            return $this->states;
        }

        try {
            return $this->states = Cache::rememberForever(self::CACHE_KEY, fn () => FeatureSetting::pluck('enabled', 'feature')
                ->map(fn ($enabled) => (bool) $enabled)
                ->all());
        } catch (QueryException) {
            // Antes da migração (instalação ou atualização em andamento): tudo ligado, sem guardar no cache.
            return [];
        }
    }

    public function set(User $actor, string $feature, bool $enabled): void
    {
        if (! array_key_exists($feature, Features::catalog())) {
            throw new BusinessRuleException('Módulo desconhecido.');
        }

        if (! Features::contracted($feature)) {
            throw new BusinessRuleException('Este módulo não faz parte do plano contratado. Fale com a DevZero1 para incluí-lo.');
        }

        if (! Features::allowedBySegment($feature)) {
            throw new BusinessRuleException('Este módulo não se aplica ao segmento da loja.');
        }

        if (! $enabled) {
            $this->assertCanDisable($feature);
        }

        DB::transaction(function () use ($actor, $feature, $enabled) {
            $setting = FeatureSetting::updateOrCreate(['feature' => $feature], ['enabled' => $enabled, 'updated_by' => $actor->id]);

            $label = Features::catalog()[$feature]['label'];
            $this->audit->record(
                $enabled ? 'feature.enabled' : 'feature.disabled',
                "Módulo {$label} ".($enabled ? 'ligado.' : 'desligado.'),
                $setting,
                ['modulo' => $feature],
            );
        });

        Cache::forget(self::CACHE_KEY);
        $this->states = null;
    }

    /** Desligar não pode deixar nada em aberto que só o módulo resolve. */
    private function assertCanDisable(string $feature): void
    {
        $problem = match ($feature) {
            'crediario' => Receivable::crediario()->pending()->exists()
                ? 'Há parcelas de crediário em aberto. Receba ou renegocie as parcelas antes de desligar o crediário.' : null,
            'condicional' => Consignment::whereIn('status', [Consignment::OPEN, Consignment::AWAITING_SALE])->exists()
                ? 'Há condicionais em aberto. Faça o acerto de todas antes de desligar a venda condicional.' : null,
            'lojas' => Store::active()->count() > 1
                ? 'Há mais de uma loja ativa. Desative as filiais antes de desligar o módulo de várias lojas.'
                : (StockTransfer::where('status', StockTransfer::IN_TRANSIT)->exists()
                    ? 'Há transferências a caminho. Receba ou cancele as transferências antes de desligar.' : null),
            default => null,
        };

        if ($problem !== null) {
            throw new BusinessRuleException($problem);
        }
    }
}
