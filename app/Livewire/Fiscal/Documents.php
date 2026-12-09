<?php

namespace App\Livewire\Fiscal;

use App\Exceptions\BusinessRuleException;
use App\Livewire\Concerns\HandlesBusinessRules;
use App\Models\FiscalDocument;
use App\Models\Store;
use App\Services\NfceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** NFC-e emitidas: situação de cada nota, nova tentativa e inutilização de números. */
#[Title('Notas fiscais')]
class Documents extends Component
{
    use HandlesBusinessRules;
    use WithPagination;

    /** Filtros especiais além das situações. */
    public const OPEN_FILTER = 'abertas';

    public const VOID_FILTER = 'inutilizar';

    #[Url]
    public string $status = '';

    #[Url]
    public string $storeId = '';

    #[Url]
    public string $search = '';

    public ?int $voidingId = null;

    public string $voidReason = '';

    public function mount(): void
    {
        Gate::authorize('fiscal.ver');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'storeId', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function retry(int $id, NfceService $nfce): void
    {
        Gate::authorize('fiscal.emitir');
        $document = FiscalDocument::with('sale')->findOrFail($id);

        try {
            $document = $nfce->emitForSale($document->sale, Auth::user());
            $document->isAuthorized()
                ? session()->now('success', "NFC-e {$document->formattedNumber()} autorizada.")
                : session()->now('error', "A NFC-e da venda #{$document->sale->number()} não foi autorizada: {$document->error_message}");
        } catch (BusinessRuleException $exception) {
            session()->now('error', $exception->getMessage());
        }
    }

    public function startVoid(int $id): void
    {
        Gate::authorize('fiscal.configurar');
        $this->voidingId = $id;
        $this->voidReason = '';
        $this->resetErrorBag();
    }

    public function void(NfceService $nfce): void
    {
        Gate::authorize('fiscal.configurar');
        $this->validate(['voidReason' => ['required', 'string', 'min:'.NfceService::MIN_REASON, 'max:255']], [], ['voidReason' => 'justificativa']);

        if ($this->attempt(fn () => $nfce->voidNumber(FiscalDocument::findOrFail($this->voidingId), $this->voidReason, Auth::user()), 'Número inutilizado.')) {
            $this->reset('voidingId', 'voidReason');
        }
    }

    private function query(): Builder
    {
        $search = trim($this->search);

        return FiscalDocument::query()
            ->with(['sale:id,status,total,created_at,user_id', 'store:id,name'])
            ->when($this->status === self::OPEN_FILTER, fn ($query) => $query->open())
            ->when($this->status === self::VOID_FILTER, fn ($query) => $query->where('status', FiscalDocument::DISCARDED)->whereNotNull('number')->whereNull('voided_at'))
            ->when(isset(FiscalDocument::STATUS_LABELS[$this->status]), fn ($query) => $query->where('status', $this->status))
            ->when($this->storeId !== '', fn ($query) => $query->where('store_id', (int) $this->storeId))
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                $digits = preg_replace('/\D/', '', $search);
                $query->where('access_key', $digits ?: $search);

                if ($digits !== '' && strlen($digits) <= 9) {
                    $query->orWhere('number', (int) $digits)->orWhere('sale_id', (int) $digits);
                }
            }))
            ->latest('id');
    }

    public function render(): View
    {
        return view('livewire.fiscal.documents', [
            'documents' => $this->query()->paginate(20),
            'stores' => Store::ordered()->get(['id', 'name']),
            'statuses' => FiscalDocument::STATUS_LABELS,
            'counts' => [
                'abertas' => FiscalDocument::open()->count(),
                'inutilizar' => FiscalDocument::where('status', FiscalDocument::DISCARDED)->whereNotNull('number')->whereNull('voided_at')->count(),
            ],
        ]);
    }
}
