<?php

namespace App\Livewire\Fiscal;

use App\Livewire\Concerns\HandlesBusinessRules;
use App\Models\Category;
use App\Models\Product;
use App\Models\TaxProfile;
use App\Services\ProductFiscalService;
use App\Support\Fiscal\FiscalCodes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('Classificação fiscal')]
class ProductClassification extends Component
{
    use HandlesBusinessRules;
    use WithFileUploads;
    use WithPagination;

    #[Url(as: 'busca')]
    public string $search = '';

    #[Url(as: 'categoria')]
    public string $categoryId = '';

    #[Url(as: 'situacao')]
    public string $situation = 'sem_ncm';

    #[Locked]
    public ?int $editingId = null;

    public string $ncm = '';

    public string $cest = '';

    public string $origin = '0';

    public string $taxProfileId = '';

    public bool $showBulk = false;

    public string $bulkCategoryId = '';

    public string $bulkNcm = '';

    public string $bulkCest = '';

    public string $bulkOrigin = '';

    public string $bulkProfileId = '';

    public bool $bulkOnlyMissing = true;

    public bool $showSheet = false;

    public $sheetFile = null;

    /** @var array<int, array<string, mixed>> */
    #[Locked]
    public array $sheetChanges = [];

    /** @var list<string> */
    #[Locked]
    public array $sheetErrors = [];

    #[Locked]
    public ?int $sheetRows = null;

    public function mount(): void
    {
        Gate::authorize('fiscal.produtos');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'categoryId', 'situation'], true)) {
            $this->resetPage();
        }
    }

    public function edit(int $id): void
    {
        $product = Product::findOrFail($id);
        $this->editingId = $product->id;
        $this->ncm = FiscalCodes::formatNcm($product->ncm);
        $this->cest = FiscalCodes::formatCest($product->cest);
        $this->origin = (string) $product->origin;
        $this->taxProfileId = (string) $product->tax_profile_id;
        $this->resetValidation();
        // O formulário abre no alto da lista: leva o cursor (e a rolagem) até ele.
        $this->js("setTimeout(() => document.getElementById('ncm')?.focus(), 50)");
    }

    public function cancelEdit(): void
    {
        $this->reset('editingId', 'ncm', 'cest', 'origin', 'taxProfileId');
    }

    public function save(ProductFiscalService $service): void
    {
        Gate::authorize('fiscal.produtos');

        $this->validate([
            'ncm' => ['required', fn ($a, $value, $fail) => FiscalCodes::isNcm($value) ? null : $fail('O NCM tem 8 números (ex.: 6109.10.00).')],
            'cest' => ['nullable', fn ($a, $value, $fail) => FiscalCodes::isCest($value) ? null : $fail('O CEST tem 7 números (ex.: 28.038.00).')],
            'origin' => ['required', Rule::in(array_map('strval', array_keys(FiscalCodes::ORIGINS)))],
            'taxProfileId' => ['nullable', Rule::exists('tax_profiles', 'id')->where('is_active', true)],
        ], [], ['ncm' => 'NCM', 'cest' => 'CEST', 'origin' => 'origem', 'taxProfileId' => 'perfil fiscal']);

        $ok = $this->attempt(fn () => $service->classify(Product::findOrFail($this->editingId), [
            'ncm' => $this->ncm, 'cest' => $this->cest, 'origin' => $this->origin, 'tax_profile_id' => $this->taxProfileId,
        ], Auth::user()), 'Classificação salva.');

        if ($ok) {
            $this->cancelEdit();
        }
    }

    public function applyBulk(ProductFiscalService $service): void
    {
        Gate::authorize('fiscal.produtos');

        $this->validate([
            'bulkCategoryId' => ['required', Rule::exists('categories', 'id')],
            'bulkNcm' => ['nullable', fn ($a, $value, $fail) => FiscalCodes::isNcm($value) ? null : $fail('O NCM tem 8 números (ex.: 6109.10.00).')],
            'bulkCest' => ['nullable', fn ($a, $value, $fail) => FiscalCodes::isCest($value) ? null : $fail('O CEST tem 7 números (ex.: 28.038.00).')],
            'bulkOrigin' => ['nullable', Rule::in(array_map('strval', array_keys(FiscalCodes::ORIGINS)))],
            'bulkProfileId' => ['nullable', Rule::exists('tax_profiles', 'id')->where('is_active', true)],
        ], [], ['bulkCategoryId' => 'categoria', 'bulkNcm' => 'NCM', 'bulkCest' => 'CEST', 'bulkOrigin' => 'origem', 'bulkProfileId' => 'perfil fiscal']);

        $data = array_filter([
            'ncm' => $this->bulkNcm, 'cest' => $this->bulkCest, 'origin' => $this->bulkOrigin, 'tax_profile_id' => $this->bulkProfileId,
        ], fn ($value) => $value !== '');

        $count = 0;
        $ok = $this->attempt(function () use ($service, $data, &$count) {
            $count = $service->applyToCategory((int) $this->bulkCategoryId, $data, $this->bulkOnlyMissing, Auth::user());
        }, 'Aplicado.');

        if ($ok) {
            session()->now('success', $count === 1 ? '1 produto atualizado.' : "{$count} produtos atualizados.");
            $this->reset('showBulk', 'bulkCategoryId', 'bulkNcm', 'bulkCest', 'bulkOrigin', 'bulkProfileId', 'bulkOnlyMissing');
        }
    }

    public function analyzeSheet(ProductFiscalService $service): void
    {
        Gate::authorize('fiscal.produtos');
        $this->validate(['sheetFile' => ['required', 'file', 'mimes:csv,txt', 'max:5120']], ['sheetFile.mimes' => 'Envie a planilha salva como CSV.'], ['sheetFile' => 'planilha']);

        $result = $service->analyzeSheet($this->sheetFile->getRealPath());
        $this->sheetChanges = $result['changes'];
        $this->sheetErrors = $result['errors'];
        $this->sheetRows = $result['rows'];
        $this->sheetFile->delete();
        $this->sheetFile = null;
    }

    public function importSheet(ProductFiscalService $service): void
    {
        Gate::authorize('fiscal.produtos');

        if ($this->sheetErrors !== []) {
            session()->now('error', 'Corrija os erros da planilha e confira de novo antes de gravar.');

            return;
        }

        $count = count($this->sheetChanges);

        if ($this->attempt(fn () => $service->importSheet($this->sheetChanges, Auth::user()), $count === 1 ? '1 produto atualizado pela planilha.' : "{$count} produtos atualizados pela planilha.")) {
            $this->reset('showSheet', 'sheetChanges', 'sheetErrors', 'sheetRows');
        }
    }

    public function render(): View
    {
        $term = trim($this->search);
        $substitution = TaxProfile::where(fn ($q) => $q->whereIn('icms_csosn', FiscalCodes::SUBSTITUTION)->orWhereIn('icms_cst', FiscalCodes::SUBSTITUTION))->pluck('id');
        $default = TaxProfile::default();

        $products = Product::with(['category.parent', 'taxProfile'])
            ->where('is_active', true)
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('name', 'like', "%{$term}%")
                ->orWhere('internal_code', 'like', "%{$term}%")
                ->orWhere('ncm', FiscalCodes::digits($term) ?? '-')))
            ->when(ctype_digit($this->categoryId), fn (Builder $query) => $query->whereIn('category_id', Category::idsIncludingChildren((int) $this->categoryId)))
            ->when($this->situation === 'sem_ncm', fn (Builder $query) => $query->whereNull('ncm'))
            ->when($this->situation === 'st_sem_cest', fn (Builder $query) => $query->whereNull('cest')->where(fn (Builder $q) => $q
                ->whereIn('tax_profile_id', $substitution)
                ->when($default && $substitution->contains($default->id), fn (Builder $inner) => $inner->orWhereNull('tax_profile_id'))))
            ->orderBy('name')
            ->paginate(20);

        return view('livewire.fiscal.product-classification', [
            'products' => $products,
            'categories' => Category::ordered(),
            'profiles' => TaxProfile::active()->orderBy('name')->get(),
            'defaultProfile' => $default,
            'origins' => FiscalCodes::ORIGINS,
        ]);
    }
}
