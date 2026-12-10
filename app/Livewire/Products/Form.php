<?php

namespace App\Livewire\Products;

use App\Exceptions\BusinessRuleException;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\TaxProfile;
use App\Models\VariationAttribute;
use App\Models\VariationValue;
use App\Services\ProductDeletionService;
use App\Services\ProductService;
use App\Services\StockEntryService;
use App\Support\CurrentStore;
use App\Support\Features;
use App\Support\Fiscal\FiscalCodes;
use App\Support\Quantity;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Form extends Component
{
    use WithFileUploads;

    private const MAX_COMBINATIONS = 200;

    private const IMAGE_RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'];

    #[Locked]
    public ?int $productId = null;

    public string $name = '';

    public string $description = '';

    public string $categoryId = '';

    public string $brandId = '';

    public string $supplierId = '';

    public string $internalCode = '';

    public string $sku = '';

    public string $costPrice = '0.00';

    public string $salePrice = '0.00';

    public bool $isActive = true;

    public bool $tracksSerial = false;

    public string $warrantyMonths = '';

    /** Unidade de venda: un, m ou kg (App\Support\Quantity). */
    public string $unit = Quantity::UNIT;

    /** A unidade só muda enquanto o produto não tem movimentação. */
    #[Locked]
    public bool $unitLocked = false;

    /** Classificação fiscal (NFC-e). */
    public string $ncm = '';

    public string $cest = '';

    public string $origin = '0';

    public string $taxProfileId = '';

    /** @var array<int, list<string>> */
    public array $selectedValues = [];

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var list<int> */
    #[Locked]
    public array $removedVariantIds = [];

    public array $uploads = [];

    /** @var list<int> */
    #[Locked]
    public array $removedImageIds = [];

    #[Locked]
    public ?int $primaryImageId = null;

    public function mount($product = null): void
    {
        foreach (VariationAttribute::pluck('id') as $attributeId) {
            $this->selectedValues[$attributeId] = [];
        }

        if ($product === null) {
            Gate::authorize('produtos.criar');
            $this->rows = [$this->blankRow([], 'Único')];

            return;
        }

        Gate::authorize('produtos.editar');
        $this->load(Product::with('variants.values.attribute')->findOrFail($product));
    }

    private function load(Product $product): void
    {
        $canSeeCost = Auth::user()->can('produtos.ver_custo');

        $this->productId = $product->id;
        $this->name = $product->name;
        $this->description = (string) $product->description;
        $this->categoryId = (string) $product->category_id;
        $this->brandId = (string) $product->brand_id;
        $this->supplierId = (string) $product->supplier_id;
        $this->internalCode = (string) $product->internal_code;
        $this->sku = (string) $product->sku;
        $this->costPrice = $canSeeCost ? (string) $product->cost_price : '0.00';
        $this->salePrice = (string) $product->sale_price;
        $this->isActive = $product->is_active;
        $this->tracksSerial = $product->tracks_serial;
        $this->warrantyMonths = (string) ($product->warranty_months ?? '');
        $this->unit = $product->unit;
        $this->unitLocked = $product->variants->contains(fn ($variant) => $variant->hasHistory() || $variant->stock_on_hand !== 0);
        $this->ncm = FiscalCodes::formatNcm($product->ncm);
        $this->cest = FiscalCodes::formatCest($product->cest);
        $this->origin = (string) $product->origin;
        $this->taxProfileId = (string) $product->tax_profile_id;

        foreach ($product->variants as $variant) {
            if ($product->variants->count() > 1 && $variant->isRetired()) {
                continue;
            }

            foreach ($variant->values as $value) {
                $this->selectedValues[$value->variation_attribute_id][] = (string) $value->id;
            }

            $this->rows[] = [
                'id' => $variant->id,
                'value_ids' => $variant->values->pluck('id')->all(),
                'key' => $variant->combination_key,
                'label' => $variant->label(),
                'sku' => $variant->sku,
                'barcode' => (string) $variant->barcode,
                'cost_price' => $canSeeCost ? (string) $variant->cost_price : '0.00',
                'sale_price' => (string) $variant->sale_price,
                'min_stock' => Quantity::toInput($variant->min_stock, $product->unit),
                'is_active' => $variant->is_active,
                'on_hand' => $variant->stock_on_hand,
                'initial_stock' => '',
                'can_remove' => ! $variant->hasHistory(),
            ];
        }

        foreach ($this->selectedValues as $attributeId => $values) {
            $this->selectedValues[$attributeId] = array_values(array_unique($values));
        }
    }

    /** @param list<int> $valueIds */
    private function blankRow(array $valueIds, string $label): array
    {
        return [
            'id' => null,
            'value_ids' => $valueIds,
            'key' => implode('-', $valueIds),
            'label' => $label,
            'sku' => '',
            'barcode' => '',
            'cost_price' => $this->costPrice,
            'sale_price' => $this->salePrice,
            'min_stock' => '0',
            'is_active' => true,
            'on_hand' => 0,
            'initial_stock' => '',
            'can_remove' => true,
        ];
    }

    /** Com número de série o estoque inicial some da tela: as unidades entram pela entrada de mercadorias. */
    public function updatedTracksSerial(): void
    {
        if ($this->tracksSerial) {
            foreach ($this->rows as $index => $row) {
                $this->rows[$index]['initial_stock'] = '';
            }
        }
    }

    /** Por metro ou quilo não há número de série. */
    public function updatedUnit(): void
    {
        if (Quantity::isFractional($this->unit)) {
            $this->tracksSerial = false;
        }
    }

    /** Quantidade usada pelo botão "Adicionar em todas". */
    public string $initialForAll = '';

    public function applyInitialStock(): void
    {
        $quantity = Quantity::parse($this->initialForAll, $this->unit) > 0 ? trim($this->initialForAll) : '';

        foreach ($this->rows as $index => $row) {
            $this->rows[$index]['initial_stock'] = $quantity;
        }
    }

    /** Monta a grade com todas as combinações dos valores marcados. */
    public function generate(): void
    {
        $combinations = $this->combinations();

        if (count($combinations) > self::MAX_COMBINATIONS) {
            $this->addError('selectedValues', 'Limite de '.self::MAX_COMBINATIONS.' combinações por produto. Reduza os valores marcados.');

            return;
        }

        $values = VariationValue::with('attribute')->whereIn('id', array_merge(...$combinations))->get()->keyBy('id');
        $wanted = [];

        foreach ($combinations as $combination) {
            sort($combination);
            $wanted[implode('-', $combination)] = $combination;
        }

        $this->rows = collect($this->rows)
            ->filter(function (array $row) use ($wanted) {
                if (array_key_exists($row['key'], $wanted)) {
                    return true;
                }

                if (! $row['id']) {
                    return false;
                }

                // O item "Único" ainda sem histórico dá lugar às combinações.
                if ($row['key'] === '' && $row['can_remove']) {
                    $this->removedVariantIds[] = $row['id'];

                    return false;
                }

                return true;
            })
            ->values()
            ->all();

        $existing = array_column($this->rows, 'key');

        foreach ($wanted as $key => $combination) {
            if (! in_array((string) $key, array_map('strval', $existing), true)) {
                $this->rows[] = $this->blankRow($combination, $this->labelFor($combination, $values));
            }
        }

        $this->resetValidation('selectedValues');
    }

    /** @return list<list<int>> */
    private function combinations(): array
    {
        $result = [[]];

        foreach ($this->selectedValues as $values) {
            if ($values === []) {
                continue;
            }

            $next = [];

            foreach ($result as $partial) {
                foreach ($values as $value) {
                    $next[] = [...$partial, (int) $value];

                    if (count($next) > self::MAX_COMBINATIONS) {
                        return $next;
                    }
                }
            }

            $result = $next;
        }

        return $result;
    }

    /** @param list<int> $valueIds */
    private function labelFor(array $valueIds, Collection $values): string
    {
        $label = collect($valueIds)
            ->map(fn (int $id) => $values[$id])
            ->sortBy(fn (VariationValue $value) => [$value->attribute->position, $value->attribute->id])
            ->pluck('value')
            ->implode(' / ');

        return $label !== '' ? $label : 'Único';
    }

    public function applyBasePrices(): void
    {
        foreach ($this->rows as $index => $row) {
            $this->rows[$index]['sale_price'] = $this->salePrice;
            $this->rows[$index]['cost_price'] = $this->costPrice;
        }
    }

    public function removeRow(int $index): void
    {
        $row = $this->rows[$index] ?? null;

        if (! $row || ! $row['can_remove']) {
            return;
        }

        if ($row['id']) {
            $this->removedVariantIds[] = $row['id'];
        }

        unset($this->rows[$index]);
        $this->rows = array_values($this->rows);
    }

    /** Administrador: exclui a variação já gravada, com o histórico de estoque dela. */
    public function deleteVariant(int $variantId, ProductDeletionService $deletion): void
    {
        Gate::authorize('produtos.editar');

        $variant = ProductVariant::where('product_id', $this->productId)->findOrFail($variantId);

        try {
            $deletion->deleteVariant(Auth::user(), $variant);
        } catch (BusinessRuleException $exception) {
            session()->now('error', $exception->getMessage());

            return;
        }

        session()->flash('success', "Variação {$variant->sku} excluída.");
        $this->redirectRoute('products.edit', ['product' => $this->productId]);
    }

    /** Administrador: exclui o produto inteiro, se nenhuma variação tiver venda ou outro vínculo. */
    public function deleteProduct(ProductDeletionService $deletion): void
    {
        Gate::authorize('produtos.editar');

        $product = Product::findOrFail($this->productId);

        try {
            $deletion->deleteProduct(Auth::user(), $product);
        } catch (BusinessRuleException $exception) {
            session()->now('error', $exception->getMessage());

            return;
        }

        session()->flash('success', "Produto {$product->name} excluído.");
        $this->redirectRoute('products.index');
    }

    public function updatedUploads(): void
    {
        try {
            $this->validate(['uploads.*' => self::IMAGE_RULES], [
                'uploads.*.image' => 'Envie apenas imagens.',
                'uploads.*.mimes' => 'Use imagens JPG, PNG ou WEBP.',
                'uploads.*.max' => 'Cada imagem pode ter no máximo 5 MB.',
            ]);
        } catch (ValidationException $exception) {
            $this->uploads = [];
            throw $exception;
        }
    }

    public function removeUpload(int $index): void
    {
        unset($this->uploads[$index]);
        $this->uploads = array_values($this->uploads);
    }

    public function removeImage(int $imageId): void
    {
        $this->removedImageIds[] = $imageId;

        if ($this->primaryImageId === $imageId) {
            $this->primaryImageId = null;
        }
    }

    public function makePrimary(int $imageId): void
    {
        $this->primaryImageId = $imageId;
    }

    private function rulesFor(): array
    {
        $money = ['required', 'numeric', 'min:0', 'max:99999999.99'];
        $code = ['nullable', 'string', 'regex:/^[A-Za-z0-9._-]+$/'];

        $rules = [
            'name' => ['required', 'string', 'min:2', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'categoryId' => ['required', 'exists:categories,id'],
            'brandId' => ['nullable', 'exists:brands,id'],
            'supplierId' => ['nullable', 'exists:suppliers,id'],
            'internalCode' => [...$code, 'max:30', Rule::unique('products', 'internal_code')->ignore($this->productId)],
            'sku' => [...$code, 'max:64', Rule::unique('products', 'sku')->ignore($this->productId)],
            'costPrice' => $money,
            'salePrice' => $money,
            'isActive' => ['boolean'],
            'tracksSerial' => ['boolean'],
            'warrantyMonths' => ['nullable', 'integer', 'min:0', 'max:120'],
            'unit' => ['required', Rule::in(array_keys(Quantity::UNITS))],
            'ncm' => ['nullable', fn ($a, $value, $fail) => FiscalCodes::isNcm($value) ? null : $fail('O NCM tem 8 números (ex.: 6109.10.00).')],
            'cest' => ['nullable', fn ($a, $value, $fail) => FiscalCodes::isCest($value) ? null : $fail('O CEST tem 7 números (ex.: 28.038.00).')],
            'origin' => ['required', Rule::in(array_map('strval', array_keys(FiscalCodes::ORIGINS)))],
            'taxProfileId' => ['nullable', Rule::exists('tax_profiles', 'id')->where(fn ($query) => $query
                ->where('is_active', true)
                ->when($this->productId, fn ($q) => $q->orWhere('id', Product::whereKey($this->productId)->value('tax_profile_id'))))],
            'rows' => ['required', 'array', 'min:1', 'max:'.self::MAX_COMBINATIONS],
            'uploads.*' => self::IMAGE_RULES,
        ];

        // Por metro ou quilo, as quantidades aceitam até três casas decimais.
        $amount = Quantity::isFractional($this->unit) ? ['numeric', 'decimal:0,3'] : ['integer'];

        foreach ($this->rows as $i => $row) {
            $rules["rows.{$i}.sku"] = [...$code, 'max:64', Rule::unique('product_variants', 'sku')->ignore($row['id'])];
            $rules["rows.{$i}.barcode"] = [...$code, 'max:64', Rule::unique('product_variants', 'barcode')->ignore($row['id'])];
            $rules["rows.{$i}.cost_price"] = $money;
            $rules["rows.{$i}.sale_price"] = $money;
            $rules["rows.{$i}.min_stock"] = ['required', ...$amount, 'min:0', 'max:1000000'];
            $rules["rows.{$i}.is_active"] = ['boolean'];
            // Com número de série, as unidades entram pela entrada de mercadorias, com os números.
            $rules["rows.{$i}.initial_stock"] = $this->tracksSerial
                ? ['nullable', 'integer', 'max:0']
                : ['nullable', ...$amount, 'min:0', 'max:100000'];
        }

        return $rules;
    }

    private function attributeNames(): array
    {
        $names = [
            'name' => 'nome', 'description' => 'descrição', 'categoryId' => 'categoria', 'brandId' => 'marca',
            'supplierId' => 'fornecedor', 'internalCode' => 'código interno', 'sku' => 'SKU',
            'costPrice' => 'custo', 'salePrice' => 'preço de venda', 'rows' => 'variações',
            'warrantyMonths' => 'garantia', 'ncm' => 'NCM', 'cest' => 'CEST', 'origin' => 'origem', 'taxProfileId' => 'perfil fiscal',
        ];

        foreach (array_keys($this->rows) as $i) {
            $names["rows.{$i}.sku"] = 'SKU';
            $names["rows.{$i}.barcode"] = 'código de barras';
            $names["rows.{$i}.cost_price"] = 'custo';
            $names["rows.{$i}.sale_price"] = 'preço';
            $names["rows.{$i}.min_stock"] = 'estoque mínimo';
            $names["rows.{$i}.initial_stock"] = 'quantidade a adicionar';
        }

        return $names;
    }

    public function save(ProductService $products): void
    {
        Gate::authorize($this->productId ? 'produtos.editar' : 'produtos.criar');

        $this->name = trim($this->name);

        if ($this->unitLocked) {
            $this->unit = Product::findOrFail($this->productId)->unit;
        }

        $this->validate($this->rulesFor(), [
            'rows.*.initial_stock.max' => 'Com número de série, registre o estoque pela entrada de mercadorias, informando os números.',
        ], $this->attributeNames());

        $nullable = fn (string $value) => $value === '' ? null : $value;

        $data = [
            'name' => $this->name,
            'description' => $nullable($this->description),
            'category_id' => (int) $this->categoryId,
            'brand_id' => $this->brandId === '' ? null : (int) $this->brandId,
            'supplier_id' => $this->supplierId === '' ? null : (int) $this->supplierId,
            'internal_code' => $nullable($this->internalCode),
            'sku' => $nullable($this->sku),
            'cost_price' => $this->costPrice,
            'sale_price' => $this->salePrice,
            'is_active' => $this->isActive,
            'tracks_serial' => $this->tracksSerial,
            'warranty_months' => $this->warrantyMonths === '' ? null : (int) $this->warrantyMonths,
            'unit' => $this->unit,
            'ncm' => $this->ncm,
            'cest' => $this->cest,
            'origin' => $this->origin,
            'tax_profile_id' => $this->taxProfileId,
        ];

        if ($this->unitLocked) {
            unset($data['unit']);
        }

        // O estoque mínimo vai ao serviço na escala guardada (milésimos por metro ou quilo).
        $rows = array_map(fn (array $row) => ['min_stock' => Quantity::parse($row['min_stock'], $this->unit)] + $row, array_values($this->rows));

        try {
            $product = $products->save(
                Auth::user(),
                $this->productId ? Product::findOrFail($this->productId) : null,
                $data,
                $rows,
                $this->removedVariantIds,
                $this->uploads,
                $this->removedImageIds,
                $this->primaryImageId,
            );
        } catch (BusinessRuleException $exception) {
            session()->now('error', $exception->getMessage());

            return;
        }

        $message = 'Produto salvo.';
        $entryId = $this->registerInitialStock($product);

        if ($entryId) {
            $message = $this->productId ? 'Produto salvo e estoque adicionado.' : 'Produto salvo e estoque inicial registrado.';
            session()->flash('labels_entry', $entryId);
        }

        session()->flash('success', $message);
        $this->redirectRoute('products.index');
    }

    /**
     * A quantidade digitada em "Adicionar" (variação nova ou já cadastrada) é somada
     * ao saldo da loja atual por uma entrada de mercadorias.
     */
    private function registerInitialStock(Product $product): ?int
    {
        $wanted = collect($this->rows)
            ->filter(fn (array $row) => Quantity::parse($row['initial_stock'] ?? '', $product->unit) > 0);

        if ($wanted->isEmpty() || $product->tracks_serial || ! Gate::allows('estoque.entrada')) {
            return null;
        }

        $variants = $product->variants()->get();
        $byId = $variants->keyBy('id');
        $byKey = $variants->keyBy('combination_key');

        $items = $wanted->map(function (array $row) use ($byId, $byKey, $product) {
            $variant = $row['id'] ? ($byId[$row['id']] ?? null) : ($byKey[$row['key']] ?? null);

            return $variant ? [
                'variant_id' => $variant->id,
                'quantity' => Quantity::parse($row['initial_stock'], $product->unit),
                'unit_cost' => Gate::allows('produtos.ver_custo') ? $row['cost_price'] : null,
            ] : null;
        })->filter()->values()->all();

        if ($items === []) {
            return null;
        }

        $notes = $this->productId ? "Estoque adicionado na edição do produto {$product->name}" : 'Estoque inicial do cadastro';

        return app(StockEntryService::class)->register(Auth::user(), $product->supplier_id, null, $notes, $items)->id;
    }

    public function render(): View
    {
        $selectable = fn ($item, string $current) => $item->is_active || (string) $item->id === $current;

        // Exclusão definitiva (só Administrador): variações sem venda nem outro vínculo.
        $deletableIds = [];
        $canDeleteProduct = false;

        if ($this->productId && Auth::user()->isAdministrator()) {
            $variantIds = ProductVariant::where('product_id', $this->productId)->pluck('id')->all();
            $deletableIds = app(ProductDeletionService::class)->deletableIds($variantIds);
            $canDeleteProduct = count($deletableIds) === count($variantIds);
        }

        return view('livewire.products.form', [
            'categories' => Category::ordered()->filter(fn ($c) => $selectable($c, $this->categoryId)),
            'brands' => Brand::orderBy('name')->get()->filter(fn ($b) => $selectable($b, $this->brandId)),
            'suppliers' => Supplier::orderBy('name')->get()->filter(fn ($s) => $selectable($s, $this->supplierId)),
            'variationAttributes' => VariationAttribute::with('values')->orderBy('position')->orderBy('id')->get(),
            'images' => $this->productId
                ? Product::findOrFail($this->productId)->images()->whereNotIn('id', $this->removedImageIds)->get()
                : collect(),
            'canSeeCost' => Auth::user()->can('produtos.ver_custo'),
            'canEnterStock' => Auth::user()->can('estoque.entrada'),
            'deletableIds' => $deletableIds,
            'canDeleteProduct' => $canDeleteProduct,
            'variantCount' => $this->productId ? ProductVariant::where('product_id', $this->productId)->count() : 0,
            'storeName' => CurrentStore::multiple() ? CurrentStore::store()->name : null,
            'maxImages' => ProductService::MAX_IMAGES,
            'fractional' => Quantity::isFractional($this->unit),
            'qtyStep' => Quantity::isFractional($this->unit) ? '0.001' : '1',
            'taxProfiles' => TaxProfile::orderBy('name')->get()->filter(fn ($p) => $p->is_active || (string) $p->id === $this->taxProfileId),
            'defaultTaxProfile' => TaxProfile::default(),
            'origins' => FiscalCodes::ORIGINS,
            // Módulos desligados escondem os campos; os valores gravados no produto são mantidos.
            'warrantyEnabled' => Features::enabled('garantia'),
            'fiscalEnabled' => Features::enabled('fiscal'),
        ])->title($this->productId ? 'Editar produto' : 'Novo produto');
    }
}
