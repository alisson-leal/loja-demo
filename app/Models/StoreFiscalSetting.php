<?php

namespace App\Models;

use App\Support\Fiscal\Cnpj;
use App\Support\Fiscal\FiscalCodes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dados fiscais de uma loja para emitir NFC-e. O CSC, o certificado e a senha
 * ficam criptografados com a APP_KEY e nunca saem em listas, logs ou na tela.
 */
class StoreFiscalSetting extends Model
{
    public const HOMOLOGATION = 'homologacao';

    public const PRODUCTION = 'producao';

    /** Dias antes do vencimento em que o certificado passa a gerar aviso. */
    public const CERTIFICATE_WARNING_DAYS = 30;

    protected $fillable = [
        'store_id', 'legal_name', 'cnpj', 'state_registration', 'municipal_registration', 'tax_regime',
        'zip', 'street', 'number', 'complement', 'district', 'city_code', 'city_name', 'state',
        'nfce_series', 'nfce_next_number', 'csc_id',
    ];

    protected $hidden = ['csc_token', 'certificate', 'certificate_password'];

    protected function casts(): array
    {
        return [
            'tax_regime' => 'integer',
            'nfce_enabled' => 'boolean',
            'nfce_series' => 'integer',
            'nfce_next_number' => 'integer',
            'csc_token' => 'encrypted',
            'certificate' => 'encrypted',
            'certificate_password' => 'encrypted',
            'certificate_valid_until' => 'datetime',
            'certificate_uploaded_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function isProduction(): bool
    {
        return $this->environment === self::PRODUCTION;
    }

    public function hasCertificate(): bool
    {
        return $this->certificate_valid_until !== null;
    }

    public function certificateExpired(): bool
    {
        return $this->hasCertificate() && $this->certificate_valid_until->isPast();
    }

    /** Dias até o vencimento do certificado (negativo se já venceu). */
    public function certificateDaysLeft(): ?int
    {
        return $this->hasCertificate() ? (int) floor(now()->diffInDays($this->certificate_valid_until, false)) : null;
    }

    public function hasCsc(): bool
    {
        return filled($this->csc_id) && $this->getRawOriginal('csc_token') !== null;
    }

    public function usesCsosn(): bool
    {
        return FiscalCodes::usesCsosn($this->tax_regime);
    }

    public function regimeLabel(): string
    {
        return FiscalCodes::REGIMES[$this->tax_regime] ?? '-';
    }

    public function formattedCnpj(): string
    {
        return Cnpj::format($this->cnpj);
    }

    public function environmentLabel(): string
    {
        return $this->environment === self::PRODUCTION ? 'Produção' : 'Homologação (testes)';
    }

    /** Campos da empresa e do endereço que a NFC-e exige e ainda estão vazios. */
    public function missingCompanyFields(): array
    {
        $labels = [
            'legal_name' => 'razão social', 'cnpj' => 'CNPJ', 'state_registration' => 'inscrição estadual',
            'tax_regime' => 'regime tributário', 'zip' => 'CEP', 'street' => 'logradouro', 'number' => 'número',
            'district' => 'bairro', 'city_code' => 'código do município', 'city_name' => 'município', 'state' => 'UF',
        ];

        return array_values(array_map(fn ($field) => $labels[$field], array_filter(array_keys($labels), fn ($field) => blank($this->{$field}))));
    }
}
