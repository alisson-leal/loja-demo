<?php

namespace App\Livewire\Fiscal;

use App\Livewire\Concerns\HandlesBusinessRules;
use App\Models\Store;
use App\Models\StoreFiscalSetting;
use App\Services\FiscalSettingsService;
use App\Services\NfceService;
use App\Support\Fiscal\Cnpj;
use App\Support\Fiscal\FiscalCodes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Dados fiscais de uma loja. O CSC, o certificado e a senha nunca voltam para a
 * tela: os campos só recebem valores novos e são limpos a cada envio.
 */
class StoreSettings extends Component
{
    use HandlesBusinessRules;
    use WithFileUploads;

    #[Locked]
    public int $storeId;

    public string $legalName = '';

    public string $cnpj = '';

    public string $stateRegistration = '';

    public string $municipalRegistration = '';

    public string $taxRegime = '';

    public string $zip = '';

    public string $street = '';

    public string $number = '';

    public string $complement = '';

    public string $district = '';

    public string $cityCode = '';

    public string $cityName = '';

    public string $state = '';

    public string $nfceSeries = '1';

    public string $nfceNextNumber = '1';

    public string $cscId = '';

    public string $cscToken = '';

    public $certificateFile = null;

    public string $certificatePassword = '';

    public function mount(Store $store): void
    {
        Gate::authorize('fiscal.configurar');
        $this->storeId = $store->id;
        $settings = $store->fiscalSettings;

        if (! $settings) {
            $this->state = 'PI';

            return;
        }

        $this->legalName = (string) $settings->legal_name;
        $this->cnpj = $settings->cnpj ? Cnpj::format($settings->cnpj) : '';
        $this->stateRegistration = (string) $settings->state_registration;
        $this->municipalRegistration = (string) $settings->municipal_registration;
        $this->taxRegime = (string) $settings->tax_regime;
        $this->zip = (string) $settings->zip;
        $this->street = (string) $settings->street;
        $this->number = (string) $settings->number;
        $this->complement = (string) $settings->complement;
        $this->district = (string) $settings->district;
        $this->cityCode = (string) $settings->city_code;
        $this->cityName = (string) $settings->city_name;
        $this->state = (string) $settings->state;
        $this->nfceSeries = (string) $settings->nfce_series;
        $this->nfceNextNumber = (string) $settings->nfce_next_number;
        $this->cscId = (string) $settings->csc_id;
    }

    public function saveCompany(FiscalSettingsService $service): void
    {
        Gate::authorize('fiscal.configurar');

        $this->validate([
            'legalName' => ['required', 'string', 'min:2', 'max:150'],
            'cnpj' => ['required', 'string', 'max:18', fn ($attribute, $value, $fail) => Cnpj::isValid($value) ? null : $fail('CNPJ inválido.')],
            'stateRegistration' => ['required', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\/-]+$/'],
            'municipalRegistration' => ['nullable', 'string', 'max:20'],
            'taxRegime' => ['required', Rule::in(array_map('strval', array_keys(FiscalCodes::REGIMES)))],
            'zip' => ['required', 'regex:/^\d{5}-?\d{3}$/'],
            'street' => ['required', 'string', 'max:100'],
            'number' => ['required', 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:60'],
            'district' => ['required', 'string', 'max:60'],
            'state' => ['required', Rule::in(array_keys(FiscalCodes::STATES))],
            'cityCode' => ['required', 'regex:/^\d{7}$/'],
            'cityName' => ['required', 'string', 'max:60'],
            'nfceSeries' => ['required', 'integer', 'min:1', 'max:999'],
            'nfceNextNumber' => ['required', 'integer', 'min:1', 'max:999999999'],
        ], [
            'zip.regex' => 'CEP com 8 números.',
            'cityCode.regex' => 'O código do município no IBGE tem 7 números.',
            'stateRegistration.regex' => 'Use só números e letras na inscrição estadual.',
        ], [
            'legalName' => 'razão social', 'stateRegistration' => 'inscrição estadual', 'taxRegime' => 'regime tributário',
            'zip' => 'CEP', 'street' => 'logradouro', 'number' => 'número', 'district' => 'bairro', 'state' => 'UF',
            'cityCode' => 'código do município', 'cityName' => 'município', 'nfceSeries' => 'série', 'nfceNextNumber' => 'próximo número',
        ]);

        $this->attempt(fn () => $service->saveCompany($this->store(), [
            'legal_name' => trim($this->legalName),
            'cnpj' => $this->cnpj,
            'state_registration' => $this->stateRegistration,
            'municipal_registration' => trim($this->municipalRegistration) ?: null,
            'tax_regime' => (int) $this->taxRegime,
            'zip' => $this->zip,
            'street' => trim($this->street),
            'number' => trim($this->number),
            'complement' => trim($this->complement) ?: null,
            'district' => trim($this->district),
            'city_code' => $this->cityCode,
            'city_name' => trim($this->cityName),
            'state' => $this->state,
            'nfce_series' => (int) $this->nfceSeries,
            'nfce_next_number' => (int) $this->nfceNextNumber,
        ], Auth::user()), 'Dados fiscais salvos.');

        $this->cnpj = Cnpj::format($this->cnpj);
    }

    public function saveCsc(FiscalSettingsService $service): void
    {
        Gate::authorize('fiscal.configurar');

        try {
            $this->validate([
                'cscId' => ['required', 'regex:/^\d{1,6}$/'],
                'cscToken' => ['required', 'string', 'max:36'],
            ], ['cscId.regex' => 'O identificador do CSC tem até 6 números.'], ['cscId' => 'identificador do CSC', 'cscToken' => 'CSC']);

            $this->attempt(fn () => $service->saveCsc($this->store(), $this->cscId, $this->cscToken, Auth::user()), 'CSC salvo.');
        } finally {
            $this->cscToken = '';
        }
    }

    public function uploadCertificate(FiscalSettingsService $service): void
    {
        Gate::authorize('fiscal.configurar');

        try {
            $this->validate([
                'certificateFile' => ['required', 'file', 'max:'.intdiv(FiscalSettingsService::MAX_CERTIFICATE_BYTES, 1024),
                    fn ($attribute, $value, $fail) => in_array(strtolower($value->getClientOriginalExtension()), ['pfx', 'p12'], true) ? null : $fail('Envie o arquivo .pfx ou .p12 do certificado A1.')],
                'certificatePassword' => ['required', 'string', 'max:100'],
            ], ['certificateFile.max' => 'O arquivo do certificado é grande demais. Envie o .pfx ou .p12 do certificado A1.'],
                ['certificateFile' => 'arquivo do certificado', 'certificatePassword' => 'senha do certificado']);

            $contents = (string) file_get_contents($this->certificateFile->getRealPath());
            $this->attempt(fn () => $service->uploadCertificate($this->store(), $contents, $this->certificatePassword, Auth::user()), 'Certificado digital salvo.');
        } finally {
            // O arquivo e a senha não ficam no servidor fora do banco criptografado, nem na tela.
            $this->certificateFile?->delete();
            $this->certificateFile = null;
            $this->certificatePassword = '';
        }
    }

    /** Liga ou desliga a emissão de NFC-e nas vendas desta loja. */
    public function toggleNfce(NfceService $nfce): void
    {
        Gate::authorize('fiscal.configurar');
        $enable = ! $this->store()->fiscalSettings?->nfce_enabled;

        $this->attempt(fn () => $nfce->setEnabled($this->store(), $enable, Auth::user()),
            $enable ? 'NFC-e ligada: as próximas vendas desta loja já saem com nota.' : 'NFC-e desligada nesta loja.');
    }

    public function removeCertificate(FiscalSettingsService $service): void
    {
        Gate::authorize('fiscal.configurar');
        $this->attempt(fn () => $service->removeCertificate($this->store(), Auth::user()), 'Certificado removido.');
    }

    private function store(): Store
    {
        return Store::findOrFail($this->storeId);
    }

    public function render(): View
    {
        $store = $this->store();

        return view('livewire.fiscal.store-settings', [
            'store' => $store,
            'settings' => $store->fiscalSettings()->first() ?? new StoreFiscalSetting,
            'regimes' => FiscalCodes::REGIMES,
            'states' => array_keys(FiscalCodes::STATES),
            'driverLabel' => app(NfceService::class)->gateway()->label(),
        ])->title('Dados fiscais: '.$store->name);
    }
}
