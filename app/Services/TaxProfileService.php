<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\TaxProfile;
use App\Models\User;
use App\Support\Fiscal\FiscalCodes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Perfis fiscais: cada um reúne CFOP, ICMS (CSOSN para o Simples, CST e alíquota
 * para o regime normal), PIS e COFINS. Sempre há no máximo um padrão.
 */
class TaxProfileService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array{name: string, cfop: string, icms_csosn: ?string, icms_cst: ?string, icms_rate: int,
     *     pis_cst: string, cofins_cst: string, ibscbs_cst: ?string, ibscbs_class: ?string, is_active: bool, notes: ?string}  $data
     */
    public function save(?TaxProfile $profile, array $data, User $actor): TaxProfile
    {
        $data = $this->validated($data);

        if ($profile?->is_default && ! $data['is_active']) {
            throw new BusinessRuleException('O perfil padrão não pode ser desativado. Escolha outro perfil padrão antes.');
        }

        try {
            return DB::transaction(function () use ($profile, $data) {
                $profile ??= new TaxProfile;
                $profile->fill($data);

                // O primeiro perfil cadastrado vira o padrão.
                if (! $profile->exists) {
                    $profile->is_default = ! TaxProfile::where('is_default', true)->lockForUpdate()->exists();
                }

                $profile->save();

                $this->audit->record('fiscal.profile_saved', "Perfil fiscal {$profile->name} salvo.", $profile, [
                    'cfop' => $profile->cfop,
                    'icms' => $profile->icmsSummary(),
                ]);

                return $profile;
            });
        } catch (UniqueConstraintViolationException) {
            throw new BusinessRuleException('Já existe um perfil fiscal com este nome.');
        }
    }

    public function makeDefault(TaxProfile $profile, User $actor): void
    {
        if (! $profile->is_active) {
            throw new BusinessRuleException('Ative o perfil antes de torná-lo padrão.');
        }

        DB::transaction(function () use ($profile) {
            TaxProfile::where('is_default', true)->lockForUpdate()->update(['is_default' => false]);
            $profile->forceFill(['is_default' => true])->save();
        });

        $this->audit->record('fiscal.profile_default', "Perfil fiscal {$profile->name} passou a ser o padrão.", $profile);
    }

    /** @return array<string, mixed> */
    private function validated(array $data): array
    {
        $data['name'] = trim($data['name']);
        $data['icms_csosn'] = filled($data['icms_csosn'] ?? null) ? $data['icms_csosn'] : null;
        $data['icms_cst'] = filled($data['icms_cst'] ?? null) ? $data['icms_cst'] : null;
        $data['ibscbs_cst'] = FiscalCodes::digits($data['ibscbs_cst'] ?? null);
        $data['ibscbs_class'] = FiscalCodes::digits($data['ibscbs_class'] ?? null);
        $data['icms_rate'] = $data['icms_cst'] ? (int) $data['icms_rate'] : 0;

        if (mb_strlen($data['name']) < 2) {
            throw new BusinessRuleException('Informe o nome do perfil.');
        }

        if (! FiscalCodes::isCfop($data['cfop'])) {
            throw new BusinessRuleException('O CFOP da NFC-e é de venda dentro do estado: 4 números começando com 5 (ex.: 5102).');
        }

        if (! $data['icms_csosn'] && ! $data['icms_cst']) {
            throw new BusinessRuleException('Informe o CSOSN (Simples Nacional) ou o CST do ICMS (regime normal).');
        }

        if ($data['icms_csosn'] && ! isset(FiscalCodes::CSOSN[$data['icms_csosn']])) {
            throw new BusinessRuleException('CSOSN inválido para a NFC-e.');
        }

        if ($data['icms_cst'] && ! isset(FiscalCodes::ICMS_CST[$data['icms_cst']])) {
            throw new BusinessRuleException('CST do ICMS inválido para a NFC-e.');
        }

        if ($data['icms_rate'] < 0 || $data['icms_rate'] > 10000) {
            throw new BusinessRuleException('Alíquota do ICMS inválida.');
        }

        if (in_array($data['icms_cst'], ['00', '20'], true) && $data['icms_rate'] === 0) {
            throw new BusinessRuleException("Com o CST {$data['icms_cst']}, informe a alíquota do ICMS.");
        }

        foreach (['pis_cst' => 'PIS', 'cofins_cst' => 'COFINS'] as $field => $label) {
            if (! isset(FiscalCodes::PIS_COFINS_CST[$data[$field] ?? ''])) {
                throw new BusinessRuleException("CST do {$label} inválido.");
            }
        }

        if ($data['ibscbs_cst'] !== null && strlen($data['ibscbs_cst']) !== 3) {
            throw new BusinessRuleException('O CST do IBS/CBS tem 3 números.');
        }

        if ($data['ibscbs_class'] !== null && strlen($data['ibscbs_class']) !== 6) {
            throw new BusinessRuleException('A classificação tributária do IBS/CBS (cClassTrib) tem 6 números.');
        }

        return $data;
    }
}
