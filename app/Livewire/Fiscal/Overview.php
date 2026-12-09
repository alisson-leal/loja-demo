<?php

namespace App\Livewire\Fiscal;

use App\Models\FiscalDocument;
use App\Models\Sale;
use App\Models\Store;
use App\Models\TaxProfile;
use App\Services\Fiscal\SimulatedGateway;
use App\Services\FiscalReadiness;
use App\Services\NfceService;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Painel do contador: o que já está pronto e o que falta para emitir NFC-e. */
#[Title('Situação fiscal')]
class Overview extends Component
{
    public function mount(): void
    {
        Gate::authorize('fiscal.ver');
    }

    public function render(FiscalReadiness $readiness, NfceService $nfce): View
    {
        $stores = Store::active()->ordered()->with('fiscalSettings')->get()
            ->map(fn (Store $store) => ['store' => $store, 'checks' => $readiness->storeChecks($store)]);

        return view('livewire.fiscal.overview', [
            'driverLabel' => $nfce->gateway()->label(),
            'simulated' => $nfce->gateway() instanceof SimulatedGateway,
            'openDocuments' => FiscalDocument::open()->whereHas('sale', fn ($query) => $query->where('status', Sale::COMPLETED))->count(),
            'stores' => $stores,
            'products' => $readiness->products(),
            'blocking' => $readiness->blockingCount(),
            'defaultProfile' => TaxProfile::default(),
            'profilesCount' => TaxProfile::active()->count(),
        ]);
    }
}
