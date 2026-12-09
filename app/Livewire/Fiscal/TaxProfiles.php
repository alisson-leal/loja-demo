<?php

namespace App\Livewire\Fiscal;

use App\Livewire\Concerns\HandlesBusinessRules;
use App\Models\StoreFiscalSetting;
use App\Models\TaxProfile;
use App\Services\TaxProfileService;
use App\Support\Fiscal\FiscalCodes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Perfis fiscais')]
class TaxProfiles extends Component
{
    use HandlesBusinessRules;

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $cfop = '5102';

    public string $icmsCsosn = '';

    public string $icmsCst = '';

    public string $icmsRate = '';

    public string $pisCst = '49';

    public string $cofinsCst = '49';

    public string $ibscbsCst = '';

    public string $ibscbsClass = '';

    public bool $isActive = true;

    public string $notes = '';

    private const FIELDS = ['editingId', 'showForm', 'name', 'cfop', 'icmsCsosn', 'icmsCst', 'icmsRate', 'pisCst', 'cofinsCst', 'ibscbsCst', 'ibscbsClass', 'isActive', 'notes'];

    public function mount(): void
    {
        Gate::authorize('fiscal.ver');
    }

    public function create(): void
    {
        Gate::authorize('fiscal.configurar');
        $this->reset(self::FIELDS);
        $this->showForm = true;
        $this->resetValidation();
    }

    public function edit(int $id): void
    {
        Gate::authorize('fiscal.configurar');
        $profile = TaxProfile::findOrFail($id);

        $this->editingId = $profile->id;
        $this->name = $profile->name;
        $this->cfop = $profile->cfop;
        $this->icmsCsosn = (string) $profile->icms_csosn;
        $this->icmsCst = (string) $profile->icms_cst;
        $this->icmsRate = $profile->icms_rate > 0 ? number_format($profile->icms_rate / 100, 2, '.', '') : '';
        $this->pisCst = $profile->pis_cst;
        $this->cofinsCst = $profile->cofins_cst;
        $this->ibscbsCst = (string) $profile->ibscbs_cst;
        $this->ibscbsClass = (string) $profile->ibscbs_class;
        $this->isActive = $profile->is_active;
        $this->notes = (string) $profile->notes;
        $this->showForm = true;
        $this->resetValidation();
    }

    public function save(TaxProfileService $service): void
    {
        Gate::authorize('fiscal.configurar');

        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:80', Rule::unique('tax_profiles', 'name')->ignore($this->editingId)],
            'cfop' => ['required', 'regex:/^5\d{3}$/'],
            'icmsCsosn' => ['nullable', Rule::in(array_keys(FiscalCodes::CSOSN))],
            'icmsCst' => ['nullable', Rule::in(array_keys(FiscalCodes::ICMS_CST))],
            'icmsRate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'pisCst' => ['required', Rule::in(array_keys(FiscalCodes::PIS_COFINS_CST))],
            'cofinsCst' => ['required', Rule::in(array_keys(FiscalCodes::PIS_COFINS_CST))],
            'ibscbsCst' => ['nullable', 'regex:/^\d{3}$/'],
            'ibscbsClass' => ['nullable', 'regex:/^\d{6}$/'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], [
            'cfop.regex' => 'Na NFC-e o CFOP é de venda dentro do estado: 4 números começando com 5.',
            'ibscbsCst.regex' => 'O CST do IBS/CBS tem 3 números.',
            'ibscbsClass.regex' => 'A classificação tributária tem 6 números.',
        ], [
            'name' => 'nome', 'icmsCsosn' => 'CSOSN', 'icmsCst' => 'CST do ICMS', 'icmsRate' => 'alíquota',
            'pisCst' => 'CST do PIS', 'cofinsCst' => 'CST da COFINS', 'notes' => 'observação',
        ]);

        $ok = $this->attempt(fn () => $service->save($this->editingId ? TaxProfile::findOrFail($this->editingId) : null, [
            'name' => $this->name,
            'cfop' => $this->cfop,
            'icms_csosn' => $this->icmsCsosn ?: null,
            'icms_cst' => $this->icmsCst ?: null,
            'icms_rate' => (int) round(((float) ($this->icmsRate ?: 0)) * 100),
            'pis_cst' => $this->pisCst,
            'cofins_cst' => $this->cofinsCst,
            'ibscbs_cst' => $this->ibscbsCst ?: null,
            'ibscbs_class' => $this->ibscbsClass ?: null,
            'is_active' => $this->isActive,
            'notes' => trim($this->notes) ?: null,
        ], Auth::user()), 'Perfil fiscal salvo.');

        if ($ok) {
            $this->reset(self::FIELDS);
        }
    }

    public function makeDefault(int $id, TaxProfileService $service): void
    {
        Gate::authorize('fiscal.configurar');
        $this->attempt(fn () => $service->makeDefault(TaxProfile::findOrFail($id), Auth::user()), 'Perfil padrão alterado.');
    }

    public function render(): View
    {
        $regimes = StoreFiscalSetting::whereNotNull('tax_regime')->pluck('tax_regime')->unique();

        return view('livewire.fiscal.tax-profiles', [
            'profiles' => TaxProfile::withCount('products')->orderByDesc('is_default')->orderBy('name')->get(),
            'csosnOptions' => FiscalCodes::CSOSN,
            'cstOptions' => FiscalCodes::ICMS_CST,
            'pisCofinsOptions' => FiscalCodes::PIS_COFINS_CST,
            'cfopSuggestions' => FiscalCodes::CFOP_SUGGESTIONS,
            // Sem loja configurada, mostra os dois regimes.
            'showCsosn' => $regimes->isEmpty() || $regimes->contains(fn ($r) => FiscalCodes::usesCsosn($r)),
            'showCst' => $regimes->isEmpty() || $regimes->contains(fn ($r) => ! FiscalCodes::usesCsosn($r)) || $this->icmsCst !== '',
            'canConfigure' => Auth::user()->can('fiscal.configurar'),
        ]);
    }
}
