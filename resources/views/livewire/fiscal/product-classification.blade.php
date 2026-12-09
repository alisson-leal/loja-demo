@php use App\Support\Fiscal\FiscalCodes; @endphp
<div>
    <x-flash />

    <div class="row g-2 mb-3 align-items-end">
        <div class="col-12 col-lg-4">
            <label for="search" class="form-label">Buscar</label>
            <input id="search" type="search" class="form-control" placeholder="Nome, código ou NCM" wire:model.live.debounce.300ms="search">
        </div>
        <div class="col-6 col-lg-3">
            <label for="categoryId" class="form-label">Categoria</label>
            <select id="categoryId" class="form-select" wire:model.live="categoryId">
                <option value="">Todas</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}">{{ $category->parent_id ? '— ' : '' }}{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-lg-2">
            <label for="situation" class="form-label">Mostrar</label>
            <select id="situation" class="form-select" wire:model.live="situation">
                <option value="sem_ncm">Sem NCM</option>
                <option value="st_sem_cest">Com ST e sem CEST</option>
                <option value="todos">Todos os ativos</option>
            </select>
        </div>
        <div class="col-12 col-lg-3 d-flex flex-wrap gap-2 justify-content-lg-end">
            <button type="button" class="btn btn-light" wire:click="$toggle('showBulk')"><i class="bi bi-collection" aria-hidden="true"></i> Em lote</button>
            <button type="button" class="btn btn-light" wire:click="$toggle('showSheet')"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i> Planilha</button>
        </div>
    </div>

    @if ($showBulk)
        <form wire:submit="applyBulk" class="card mb-3" novalidate>
            <div class="card-body">
                <h2 class="h6">Aplicar em lote</h2>
                <p class="small text-body-secondary">Vale para os produtos ativos da categoria e das subcategorias. Campo em branco não muda.</p>
                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label for="bulkCategoryId" class="form-label">Categoria</label>
                        <select id="bulkCategoryId" wire:model="bulkCategoryId" class="form-select @error('bulkCategoryId') is-invalid @enderror">
                            <option value="">Selecione</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->parent_id ? '— ' : '' }}{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('bulkCategoryId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-6 col-md-2"><x-text-field name="bulkNcm" label="NCM" maxlength="10" inputmode="numeric" /></div>
                    <div class="col-6 col-md-2"><x-text-field name="bulkCest" label="CEST" maxlength="9" inputmode="numeric" /></div>
                    <div class="col-12 col-md-4">
                        <label for="bulkProfileId" class="form-label">Perfil fiscal</label>
                        <select id="bulkProfileId" wire:model="bulkProfileId" class="form-select @error('bulkProfileId') is-invalid @enderror">
                            <option value="">Não mudar</option>
                            @foreach ($profiles as $profile)
                                <option value="{{ $profile->id }}">{{ $profile->name }}</option>
                            @endforeach
                        </select>
                        @error('bulkProfileId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="bulkOrigin" class="form-label">Origem</label>
                        <select id="bulkOrigin" wire:model="bulkOrigin" class="form-select @error('bulkOrigin') is-invalid @enderror">
                            <option value="">Não mudar</option>
                            @foreach ($origins as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-6 form-check-aligned">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="bulkOnlyMissing" wire:model="bulkOnlyMissing">
                            <label class="form-check-label" for="bulkOnlyMissing">Só nos produtos ainda sem NCM</label>
                        </div>
                    </div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:confirm="Aplicar a classificação aos produtos da categoria?">Aplicar</button>
                    <button type="button" class="btn btn-light" wire:click="$set('showBulk', false)">Cancelar</button>
                </div>
            </div>
        </form>
    @endif

    @if ($showSheet)
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6">Planilha fiscal para o contador</h2>
                <ol class="small mb-3">
                    <li><a href="{{ route('fiscal.products.sheet') }}">Baixe a planilha</a> com todos os produtos ativos.</li>
                    <li>O contador preenche NCM, CEST, origem e perfil fiscal (o nome, como está em Perfis fiscais). Célula em branco mantém o valor atual.</li>
                    <li>Salve como CSV, envie aqui e confira antes de gravar.</li>
                </ol>
                <form wire:submit="analyzeSheet" class="row g-2 align-items-end" novalidate>
                    <div class="col-12 col-md-8">
                        <label for="sheetFile" class="form-label">Planilha preenchida (CSV)</label>
                        <input id="sheetFile" type="file" accept=".csv,text/csv" wire:model="sheetFile" class="form-control @error('sheetFile') is-invalid @enderror">
                        @error('sheetFile') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 col-md-4">
                        <button type="submit" class="btn btn-light w-100" wire:loading.attr="disabled" wire:target="sheetFile,analyzeSheet">Conferir planilha</button>
                    </div>
                </form>

                @if ($sheetRows !== null)
                    <div class="mt-3" id="sheet-result">
                        <p class="mb-2">{{ $sheetRows }} linha(s) lida(s); <strong>{{ count($sheetChanges) }}</strong> produto(s) com alteração.</p>
                        @if ($sheetErrors !== [])
                            <div class="alert alert-danger small mb-2">
                                <strong>Corrija antes de gravar:</strong>
                                <ul class="mb-0">
                                    @foreach ($sheetErrors as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @elseif ($sheetChanges !== [])
                            <button type="button" class="btn btn-primary" wire:click="importSheet" wire:loading.attr="disabled">Gravar alterações</button>
                        @else
                            <p class="small text-body-secondary mb-0">Nada mudou em relação ao cadastro.</p>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif

    @if ($editingId)
        @php($editing = \App\Models\Product::find($editingId))
        <form wire:submit="save" class="card mb-3" novalidate>
            <div class="card-body">
                <h2 class="h6 mb-3">{{ $editing?->name }} <span class="small text-body-secondary">{{ $editing?->internal_code }} · vendido em {{ $editing?->fiscalUnit() }}</span></h2>
                <div class="row g-3">
                    <div class="col-6 col-md-2"><x-text-field name="ncm" label="NCM" required maxlength="10" inputmode="numeric" /></div>
                    <div class="col-6 col-md-2"><x-text-field name="cest" label="CEST" maxlength="9" inputmode="numeric" /></div>
                    <div class="col-12 col-md-4">
                        <label for="origin" class="form-label">Origem</label>
                        <select id="origin" wire:model="origin" class="form-select @error('origin') is-invalid @enderror">
                            @foreach ($origins as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="taxProfileId" class="form-label">Perfil fiscal</label>
                        <select id="taxProfileId" wire:model="taxProfileId" class="form-select @error('taxProfileId') is-invalid @enderror">
                            <option value="">Padrão{{ $defaultProfile ? " ({$defaultProfile->name})" : '' }}</option>
                            @foreach ($profiles as $profile)
                                <option value="{{ $profile->id }}">{{ $profile->name }}</option>
                            @endforeach
                        </select>
                        @error('taxProfileId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Salvar</button>
                    <button type="button" class="btn btn-light" wire:click="cancelEdit">Cancelar</button>
                </div>
            </div>
        </form>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <caption class="visually-hidden">Classificação fiscal dos produtos</caption>
                <thead><tr><th scope="col">Produto</th><th scope="col">NCM</th><th scope="col" class="d-none d-md-table-cell">CEST</th><th scope="col" class="d-none d-md-table-cell">Origem</th><th scope="col">Perfil</th><th scope="col" class="text-end">Ações</th></tr></thead>
                <tbody>
                    @forelse ($products as $product)
                        <tr wire:key="fiscal-product-{{ $product->id }}">
                            <td>
                                {{ $product->name }}
                                <div class="small text-body-secondary">{{ $product->internal_code }} · {{ $product->category->fullName() }}</div>
                            </td>
                            <td class="text-nowrap">{!! $product->ncm ? e(FiscalCodes::formatNcm($product->ncm)) : '<span class="badge text-bg-danger">Falta</span>' !!}</td>
                            <td class="text-nowrap d-none d-md-table-cell">{{ $product->cest ? FiscalCodes::formatCest($product->cest) : '-' }}</td>
                            <td class="d-none d-md-table-cell">{{ $product->origin }}</td>
                            <td>{{ $product->taxProfile?->name ?? 'Padrão' }}</td>
                            <td class="text-end"><button type="button" class="btn btn-sm btn-outline-primary" wire:click="edit({{ $product->id }})">Classificar</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-body-secondary py-4">Nenhum produto {{ $situation === 'todos' ? 'encontrado' : 'pendente' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $products->links() }}</div>
</div>
