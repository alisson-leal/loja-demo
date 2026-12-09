<?php

namespace App\Models;

use App\Support\Fiscal\FiscalCodes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perfil fiscal: a tributação de um grupo de produtos (CFOP, ICMS, PIS e COFINS).
 * Produto sem perfil usa o perfil padrão.
 */
class TaxProfile extends Model
{
    protected $fillable = [
        'name', 'cfop', 'icms_csosn', 'icms_cst', 'icms_rate', 'pis_cst', 'cofins_cst',
        'ibscbs_cst', 'ibscbs_class', 'is_active', 'notes',
    ];

    protected function casts(): array
    {
        return ['icms_rate' => 'integer', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function default(): ?self
    {
        return self::where('is_default', true)->first();
    }

    /** Tem o código de ICMS que o regime da loja exige (CSOSN no Simples, CST no regime normal)? */
    public function servesRegime(?int $regime): bool
    {
        return FiscalCodes::usesCsosn($regime) ? filled($this->icms_csosn) : filled($this->icms_cst);
    }

    /** Substituição tributária: o produto costuma precisar de CEST. */
    public function hasSubstitution(): bool
    {
        return in_array($this->icms_csosn, FiscalCodes::SUBSTITUTION, true)
            || in_array($this->icms_cst, FiscalCodes::SUBSTITUTION, true);
    }

    public function rateLabel(): string
    {
        return number_format($this->icms_rate / 100, 2, ',', '.').'%';
    }

    /** Resumo do ICMS para listas: "CSOSN 102 · CST 00 (18,00%)". */
    public function icmsSummary(): string
    {
        return collect([
            $this->icms_csosn ? "CSOSN {$this->icms_csosn}" : null,
            $this->icms_cst ? "CST {$this->icms_cst}".($this->icms_rate > 0 ? " ({$this->rateLabel()})" : '') : null,
        ])->filter()->implode(' · ');
    }
}
