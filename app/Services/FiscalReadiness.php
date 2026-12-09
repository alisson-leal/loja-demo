<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Store;
use App\Models\StoreFiscalSetting;
use App\Models\TaxProfile;
use App\Support\Fiscal\FiscalCodes;
use Illuminate\Support\Collection;

/**
 * O que falta para cada loja emitir NFC-e. Cada item tem a situação
 * "ok", "aviso" (funciona, mas pede atenção) ou "pendente" (impede a emissão).
 */
class FiscalReadiness
{
    public const OK = 'ok';

    public const WARNING = 'aviso';

    public const PENDING = 'pendente';

    /**
     * @return list<array{key: string, label: string, status: string, detail: string}>
     */
    public function storeChecks(Store $store): array
    {
        $settings = $store->fiscalSettings ?? new StoreFiscalSetting;
        $default = TaxProfile::default();
        $checks = [];

        $missing = $settings->exists ? $settings->missingCompanyFields() : ['todos os dados'];
        $checks[] = $this->check('empresa', 'Dados da empresa e endereço', $missing === [],
            $missing === [] ? "{$settings->legal_name} · CNPJ {$settings->formattedCnpj()} · {$settings->regimeLabel()}" : 'Falta: '.implode(', ', $missing).'.');

        if (! $settings->hasCertificate()) {
            $checks[] = $this->check('certificado', 'Certificado digital A1', false, 'Envie o arquivo .pfx da empresa e a senha.');
        } elseif ($settings->certificateExpired()) {
            $checks[] = $this->check('certificado', 'Certificado digital A1', false, 'Venceu em '.$settings->certificate_valid_until->format('d/m/Y').'. Envie o certificado renovado.');
        } else {
            $days = $settings->certificateDaysLeft();
            $detail = 'Válido até '.$settings->certificate_valid_until->format('d/m/Y').($days <= StoreFiscalSetting::CERTIFICATE_WARNING_DAYS ? " (vence em {$days} dia(s): providencie a renovação)." : '.');
            $checks[] = [...$this->check('certificado', 'Certificado digital A1', true, $detail),
                'status' => $days <= StoreFiscalSetting::CERTIFICATE_WARNING_DAYS ? self::WARNING : self::OK];
        }

        $checks[] = $this->check('csc', 'CSC da NFC-e', $settings->hasCsc(),
            $settings->hasCsc() ? "Identificador {$settings->csc_id}." : 'Gere o CSC no site da Secretaria da Fazenda do estado e informe aqui.');

        if (! $default) {
            $checks[] = $this->check('perfil', 'Perfil fiscal padrão', false, 'Cadastre ao menos um perfil fiscal.');
        } elseif ($settings->tax_regime === null) {
            $checks[] = $this->check('perfil', 'Perfil fiscal padrão', true, $default->name.'.');
        } else {
            $incompatible = $this->profilesWithoutRegime($settings->tax_regime);
            $code = $settings->usesCsosn() ? 'CSOSN' : 'CST do ICMS';
            $checks[] = $this->check('perfil', 'Perfis fiscais', $incompatible->isEmpty(),
                $incompatible->isEmpty() ? "Padrão: {$default->name}." : "Sem {$code}, exigido pelo regime da loja: ".$incompatible->implode(', ').'.');
        }

        return $checks;
    }

    /** Perfis em uso (ou o padrão) sem o código de ICMS do regime. @return Collection<int, string> */
    private function profilesWithoutRegime(int $regime): Collection
    {
        $inUse = Product::where('is_active', true)->whereNotNull('tax_profile_id')->distinct()->pluck('tax_profile_id');

        return TaxProfile::where(fn ($query) => $query->where('is_default', true)->orWhereIn('id', $inUse))
            ->get()
            ->reject(fn (TaxProfile $profile) => $profile->servesRegime($regime))
            ->pluck('name');
    }

    /**
     * Situação dos produtos ativos.
     *
     * @return array{total: int, classified: int, without_ncm: int, substitution_without_cest: int, inactive_profile: int}
     */
    public function products(): array
    {
        $active = Product::where('is_active', true);
        $default = TaxProfile::default();
        $substitution = TaxProfile::where(fn ($query) => $query->whereIn('icms_csosn', FiscalCodes::SUBSTITUTION)->orWhereIn('icms_cst', FiscalCodes::SUBSTITUTION))->pluck('id');
        $defaultIsSubstitution = $default && $substitution->contains($default->id);

        return [
            'total' => (clone $active)->count(),
            'classified' => (clone $active)->whereNotNull('ncm')->count(),
            'without_ncm' => (clone $active)->whereNull('ncm')->count(),
            'substitution_without_cest' => (clone $active)->whereNull('cest')
                ->where(fn ($query) => $query->whereIn('tax_profile_id', $substitution)
                    ->when($defaultIsSubstitution, fn ($q) => $q->orWhereNull('tax_profile_id')))
                ->count(),
            'inactive_profile' => (clone $active)->whereIn('tax_profile_id', TaxProfile::where('is_active', false)->pluck('id'))->count(),
        ];
    }

    /** Pendências que impedem a emissão, somando lojas ativas e produtos. */
    public function blockingCount(): int
    {
        $products = $this->products();
        $stores = Store::active()->with('fiscalSettings')->get()
            ->sum(fn (Store $store) => collect($this->storeChecks($store))->where('status', self::PENDING)->count());

        return $stores + ($products['without_ncm'] > 0 ? 1 : 0) + ($products['inactive_profile'] > 0 ? 1 : 0);
    }

    /** @return array{key: string, label: string, status: string, detail: string} */
    private function check(string $key, string $label, bool $ok, string $detail): array
    {
        return ['key' => $key, 'label' => $label, 'status' => $ok ? self::OK : self::PENDING, 'detail' => $detail];
    }
}
