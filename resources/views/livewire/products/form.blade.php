@php use App\Support\Money; @endphp
<div>
    <x-flash />

    <form wire:submit="save" novalidate>
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6 mb-3">Dados do produto</h2>
                <div class="row g-3">
                    <div class="col-12 col-lg-6"><x-text-field name="name" label="Nome do produto" required maxlength="150" /></div>
                    <div class="col-6 col-lg-3"><x-text-field name="internalCode" label="Código interno" maxlength="30" hint="Vazio: gerado automaticamente." /></div>
                    <div class="col-6 col-lg-3"><x-text-field name="sku" label="SKU base" maxlength="64" hint="Vazio: usa o código interno." /></div>

                    <div class="col-12 col-md-4">
                        <label for="categoryId" class="form-label">Categoria</label>
                        <select id="categoryId" required wire:model="categoryId" class="form-select @error('categoryId') is-invalid @enderror">
                            <option value="">Selecione</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->parent_id ? '— ' : '' }}{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('categoryId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        @if ($categories->isEmpty())
                            <div class="form-text"><a href="{{ route('categories.index') }}">Cadastre uma categoria primeiro.</a></div>
                        @endif
                    </div>
                    <div class="col-6 col-md-4">
                        <label for="brandId" class="form-label">Marca</label>
                        <select id="brandId" wire:model="brandId" class="form-select @error('brandId') is-invalid @enderror">
                            <option value="">Sem marca</option>
                            @foreach ($brands as $brand)
                                <option value="{{ $brand->id }}">{{ $brand->name }}</option>
                            @endforeach
                        </select>
                        @error('brandId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-6 col-md-4">
                        <label for="supplierId" class="form-label">Fornecedor</label>
                        <select id="supplierId" wire:model="supplierId" class="form-select @error('supplierId') is-invalid @enderror">
                            <option value="">Sem fornecedor</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                        @error('supplierId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-12">
                        <label for="description" class="form-label">Descrição</label>
                        <textarea id="description" rows="2" maxlength="5000" wire:model="description" class="form-control @error('description') is-invalid @enderror"></textarea>
                        @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    @if ($canSeeCost)
                        <div class="col-6 col-md-3">
                            <label for="costPrice" class="form-label">Custo base (R${{ \App\Support\Quantity::PER[$unit] ?? '' }})</label>
                            <input id="costPrice" type="number" step="0.01" min="0" wire:model.live.blur="costPrice" class="form-control @error('costPrice') is-invalid @enderror">
                            @error('costPrice') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    @endif
                    <div class="col-6 col-md-3">
                        <label for="salePrice" class="form-label">Preço base (R${{ \App\Support\Quantity::PER[$unit] ?? '' }})</label>
                        <input id="salePrice" type="number" step="0.01" min="0" wire:model.live.blur="salePrice" class="form-control @error('salePrice') is-invalid @enderror">
                        @error('salePrice') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    @if ($canSeeCost)
                        <div class="col-6 col-md-3">
                            <span class="form-label d-block">Margem</span>
                            <div class="form-control-plaintext fw-bold" id="base-margin">{{ Money::formatMargin(is_numeric($costPrice) ? $costPrice : 0, is_numeric($salePrice) ? $salePrice : 0) }}</div>
                        </div>
                    @endif
                    <div class="col-6 col-md-3 form-check-aligned">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="isActive" wire:model="isActive">
                            <label class="form-check-label" for="isActive">Produto ativo</label>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <label for="unit" class="form-label">Vendido por</label>
                        <select id="unit" wire:model.live="unit" class="form-select @error('unit') is-invalid @enderror" aria-describedby="unitHelp" @disabled($unitLocked)>
                            @foreach (\App\Support\Quantity::UNITS as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('unit') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div id="unitHelp" class="form-text">
                            @if ($unitLocked)
                                Não muda depois que o produto tem movimentação.
                            @elseif ($fractional)
                                Preço, custo e estoque por {{ $unit === 'm' ? 'metro' : 'quilo' }}. Na venda, informe {{ $unit === 'm' ? 'os metros' : 'o peso' }} (ex.: 1,5).
                            @else
                                Metro para tecidos e fitas; quilo para granel.
                            @endif
                        </div>
                    </div>
                    @if ($warrantyEnabled)
                    <div class="col-6 col-md-3">
                        <label for="warrantyMonths" class="form-label">Garantia (meses)</label>
                        <input id="warrantyMonths" type="number" step="1" min="0" max="120" placeholder="Sem garantia" wire:model="warrantyMonths" class="form-control @error('warrantyMonths') is-invalid @enderror" aria-describedby="warrantyHelp">
                        @error('warrantyMonths') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div id="warrantyHelp" class="form-text">Sai no comprovante, contada da data da venda.</div>
                    </div>
                    @unless ($fractional)
                        <div class="col-12 col-md-6 form-check-aligned">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="tracksSerial" wire:model.live="tracksSerial" aria-describedby="serialHelp">
                                <label class="form-check-label" for="tracksSerial">Controlar número de série</label>
                            </div>
                            <div id="serialHelp" class="form-text">Cada unidade tem o seu número, informado na entrada e na venda. Para eletrônicos, celulares e ferramentas.</div>
                        </div>
                    @endunless
                    @endif
                </div>
            </div>
        </div>

        @if ($fiscalEnabled)
        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6">Dados fiscais</h2>
                <p class="small text-body-secondary">Usados na nota fiscal (NFC-e). Na dúvida, confirme com o contador.</p>
                <div class="row g-3">
                    <div class="col-6 col-md-3"><x-text-field name="ncm" label="NCM" maxlength="10" inputmode="numeric" hint="8 números. Ex.: 6109.10.00" /></div>
                    <div class="col-6 col-md-3"><x-text-field name="cest" label="CEST" maxlength="9" inputmode="numeric" hint="Só com substituição tributária." /></div>
                    <div class="col-12 col-md-6">
                        <label for="taxProfileId" class="form-label">Perfil fiscal</label>
                        <select id="taxProfileId" wire:model="taxProfileId" class="form-select @error('taxProfileId') is-invalid @enderror">
                            <option value="">Padrão{{ $defaultTaxProfile ? " ({$defaultTaxProfile->name})" : '' }}</option>
                            @foreach ($taxProfiles as $profile)
                                <option value="{{ $profile->id }}">{{ $profile->name }}{{ $profile->is_active ? '' : ' (inativo)' }}</option>
                            @endforeach
                        </select>
                        @error('taxProfileId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="origin" class="form-label">Origem da mercadoria</label>
                        <select id="origin" wire:model="origin" class="form-select @error('origin') is-invalid @enderror">
                            @foreach ($origins as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('origin') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                </div>
            </div>
        </div>
        @endif

        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6">Imagens</h2>
                <p class="small text-body-secondary">Até {{ $maxImages }} imagens JPG, PNG ou WEBP, com no máximo 5 MB cada. A primeira é a principal.</p>

                <div class="d-flex flex-wrap gap-2 mb-3">
                    @foreach ($images as $image)
                        @php($isPrimary = $primaryImageId ? $image->id === $primaryImageId : $loop->first)
                        <div @class(['image-tile', 'image-tile-primary' => $isPrimary]) wire:key="image-{{ $image->id }}">
                            <img src="{{ $image->url() }}" alt="Imagem {{ $loop->iteration }} do produto">
                            <div class="d-flex gap-1">
                                @unless ($isPrimary)
                                    <button type="button" class="btn btn-sm btn-light" wire:click="makePrimary({{ $image->id }})" title="Definir como principal" aria-label="Definir imagem {{ $loop->iteration }} como principal"><i class="bi bi-star" aria-hidden="true"></i></button>
                                @endunless
                                <button type="button" class="btn btn-sm btn-light text-danger" wire:click="removeImage({{ $image->id }})" aria-label="Remover imagem {{ $loop->iteration }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                            </div>
                        </div>
                    @endforeach
                    @foreach ($uploads as $index => $upload)
                        <div class="image-tile" wire:key="upload-{{ $index }}">
                            <img src="{{ $upload->temporaryUrl() }}" alt="Nova imagem {{ $index + 1 }}">
                            <div class="d-flex gap-1">
                                <span class="small text-body-secondary">Nova</span>
                                <button type="button" class="btn btn-sm btn-light text-danger" wire:click="removeUpload({{ $index }})" aria-label="Remover nova imagem {{ $index + 1 }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <label for="uploads" class="form-label">Adicionar imagens</label>
                <input id="uploads" type="file" multiple accept="image/jpeg,image/png,image/webp" wire:model="uploads" class="form-control @error('uploads.*') is-invalid @enderror">
                @error('uploads.*') <div class="invalid-feedback">{{ $message }}</div> @enderror
                <div class="small text-body-secondary mt-1" wire:loading wire:target="uploads">Enviando imagens...</div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <h2 class="h6">Variações</h2>
                <p class="small text-body-secondary">
                    Para produto sem variações, deixe tudo desmarcado. Faltou algum valor?
                    @can('cadastros.gerir') <a href="{{ route('attributes.index') }}" target="_blank" rel="noopener">Cadastre em Variações</a> e recarregue a página. @else Peça o cadastro a um gerente. @endcan
                </p>

                <div class="row g-3 mb-3">
                    @foreach ($variationAttributes as $attribute)
                        @if ($attribute->values->isNotEmpty())
                            <div class="col-12 col-md-6" wire:key="attr-{{ $attribute->id }}">
                                <fieldset class="permission-group">
                                    <legend>{{ $attribute->name }}</legend>
                                    @foreach ($attribute->values as $value)
                                        <div class="form-check form-check-inline" wire:key="val-{{ $value->id }}">
                                            <input class="form-check-input" type="checkbox" id="val-{{ $value->id }}" value="{{ $value->id }}" wire:model="selectedValues.{{ $attribute->id }}">
                                            <label class="form-check-label" for="val-{{ $value->id }}">{{ $value->value }}</label>
                                        </div>
                                    @endforeach
                                </fieldset>
                            </div>
                        @endif
                    @endforeach
                </div>
                @error('selectedValues') <div class="alert alert-danger">{{ $message }}</div> @enderror

                <div class="d-flex flex-wrap gap-2 mb-3">
                    <button type="button" class="btn btn-outline-primary" wire:click="generate" wire:loading.attr="disabled">Gerar combinações</button>
                    <button type="button" class="btn btn-light" wire:click="applyBasePrices">Aplicar preço base a todas</button>
                    @if ($canEnterStock && ! $tracksSerial)
                        <div class="input-group w-auto">
                            <label for="initialForAll" class="visually-hidden">Quantidade a adicionar em todas as variações</label>
                            <input id="initialForAll" type="number" min="0" step="{{ $qtyStep }}" class="form-control grid-medium" placeholder="Qtd." wire:model="initialForAll">
                            <button type="button" class="btn btn-light" wire:click="applyInitialStock">Adicionar em todas</button>
                        </div>
                    @endif
                </div>
                @error('rows') <div class="alert alert-danger">{{ $message }}</div> @enderror

                <div class="table-responsive">
                    <table class="table align-middle mb-0 variant-grid">
                        <caption class="visually-hidden">Variações do produto</caption>
                        <thead>
                            <tr>
                                <th scope="col">Variação</th>
                                <th scope="col">SKU</th>
                                <th scope="col">Código de barras</th>
                                @if ($canSeeCost) <th scope="col">Custo</th> @endif
                                <th scope="col">Preço</th>
                                @if ($canSeeCost) <th scope="col">Margem</th> @endif
                                <th scope="col">Mínimo</th>
                                <th scope="col">Saldo</th>
                                @if ($canEnterStock && ! $tracksSerial) <th scope="col">Adicionar</th> @endif
                                <th scope="col">Ativa</th>
                                <th scope="col"><span class="visually-hidden">Remover</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $i => $row)
                                <tr wire:key="row-{{ $row['id'] ?? 'new-'.$row['key'] }}">
                                    <td class="text-nowrap fw-bold">{{ $row['label'] }}</td>
                                    <td>
                                        <input type="text" maxlength="64" placeholder="Automático" aria-label="SKU de {{ $row['label'] }}" wire:model="rows.{{ $i }}.sku" class="form-control form-control-sm @error('rows.'.$i.'.sku') is-invalid @enderror">
                                        @error('rows.'.$i.'.sku') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </td>
                                    <td>
                                        <input type="text" maxlength="64" aria-label="Código de barras de {{ $row['label'] }}" wire:model="rows.{{ $i }}.barcode" class="form-control form-control-sm @error('rows.'.$i.'.barcode') is-invalid @enderror">
                                        @error('rows.'.$i.'.barcode') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </td>
                                    @if ($canSeeCost)
                                        <td>
                                            <input type="number" step="0.01" min="0" aria-label="Custo de {{ $row['label'] }}" wire:model.live.blur="rows.{{ $i }}.cost_price" class="form-control form-control-sm @error('rows.'.$i.'.cost_price') is-invalid @enderror">
                                            @error('rows.'.$i.'.cost_price') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </td>
                                    @endif
                                    <td>
                                        <input type="number" step="0.01" min="0" aria-label="Preço de {{ $row['label'] }}" wire:model.live.blur="rows.{{ $i }}.sale_price" class="form-control form-control-sm @error('rows.'.$i.'.sale_price') is-invalid @enderror">
                                        @error('rows.'.$i.'.sale_price') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </td>
                                    @if ($canSeeCost)
                                        <td class="text-nowrap">{{ Money::formatMargin(is_numeric($row['cost_price']) ? $row['cost_price'] : 0, is_numeric($row['sale_price']) ? $row['sale_price'] : 0) }}</td>
                                    @endif
                                    <td>
                                        <input type="number" step="{{ $qtyStep }}" min="0" aria-label="Estoque mínimo de {{ $row['label'] }}" wire:model="rows.{{ $i }}.min_stock" class="form-control form-control-sm grid-small @error('rows.'.$i.'.min_stock') is-invalid @enderror">
                                        @error('rows.'.$i.'.min_stock') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </td>
                                    <td class="text-nowrap">{{ \App\Support\Quantity::format($row['on_hand'], $unit) }}</td>
                                    @if ($canEnterStock && ! $tracksSerial)
                                        <td>
                                            <input type="number" step="{{ $qtyStep }}" min="0" placeholder="0" aria-label="Quantidade a adicionar em {{ $row['label'] }}" wire:model="rows.{{ $i }}.initial_stock" class="form-control form-control-sm grid-small @error('rows.'.$i.'.initial_stock') is-invalid @enderror">
                                            @error('rows.'.$i.'.initial_stock') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </td>
                                    @endif
                                    <td><input class="form-check-input" type="checkbox" aria-label="{{ $row['label'] }} ativa" wire:model="rows.{{ $i }}.is_active"></td>
                                    <td>
                                        @if ($row['id'] && $variantCount > 1 && in_array($row['id'], $deletableIds, true))
                                            <button type="button" class="btn btn-sm btn-light text-danger" wire:click="deleteVariant({{ $row['id'] }})" wire:confirm="Excluir a variação {{ $row['label'] }} ({{ $row['sku'] }}) e todo o histórico de estoque dela? Esta ação não pode ser desfeita e alterações não salvas nesta tela serão perdidas." aria-label="Excluir {{ $row['label'] }}" title="Excluir variação"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                        @elseif ($row['can_remove'])
                                            <button type="button" class="btn btn-sm btn-light text-danger" wire:click="removeRow({{ $i }})" aria-label="Remover {{ $row['label'] }}"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="small text-body-secondary mt-2 mb-0">
                    @if ($canEnterStock && ! $tracksSerial)
                        Em "Adicionar", informe a quantidade que chegou de cada variação: ao salvar, ela é somada ao saldo
                        @if ($storeName) da loja {{ $storeName }} @endif
                        e registrada como entrada de mercadorias. Para reduzir o saldo, use as movimentações de estoque.
                    @elseif ($tracksSerial)
                        Com número de série, o estoque entra pela entrada de mercadorias, informando os números de cada unidade.
                    @else
                        O saldo é alterado somente pela entrada de mercadorias e pelas movimentações de estoque.
                    @endif
                </p>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 align-items-center">
            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Salvar</button>
            <a href="{{ route('products.index') }}" class="btn btn-light">Cancelar</a>
            @if ($canDeleteProduct)
                <button type="button" class="btn btn-outline-danger ms-auto" wire:click="deleteProduct" wire:confirm="Excluir o produto {{ $name }} com todas as variações, imagens e o histórico de estoque? Esta ação não pode ser desfeita.">
                    <i class="bi bi-trash" aria-hidden="true"></i> Excluir produto
                </button>
            @elseif ($productId && auth()->user()->isAdministrator())
                <span class="small text-body-secondary ms-auto">Produto com venda ou outro vínculo não pode ser excluído: desative-o.</span>
            @endif
        </div>
    </form>
</div>
