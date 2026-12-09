<div>
    <x-flash />

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <p class="mb-0 text-body-secondary">Cada perfil reúne a tributação de um grupo de produtos. Produto sem perfil usa o padrão. Confirme os códigos com o contador.</p>
        @if ($canConfigure)
            <button type="button" class="btn btn-primary" wire:click="create"><i class="bi bi-plus-lg" aria-hidden="true"></i> Novo perfil</button>
        @endif
    </div>

    @if ($showForm)
        <form wire:submit="save" class="card mb-3" novalidate>
            <div class="card-body">
                <h2 class="h6 mb-3">{{ $editingId ? 'Editar perfil fiscal' : 'Novo perfil fiscal' }}</h2>
                <div class="row g-3">
                    <div class="col-12 col-md-6"><x-text-field name="name" label="Nome" required maxlength="80" hint="Ex.: Revenda Simples Nacional, Bebidas com ST." /></div>
                    <div class="col-6 col-md-3">
                        <x-text-field name="cfop" label="CFOP" required maxlength="4" inputmode="numeric" list="cfop-suggestions" />
                        <datalist id="cfop-suggestions">
                            @foreach ($cfopSuggestions as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </datalist>
                    </div>
                    <div class="col-6 col-md-3 form-check-aligned">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="isActive" wire:model="isActive">
                            <label class="form-check-label" for="isActive">Ativo</label>
                        </div>
                    </div>

                    @if ($showCsosn)
                        <div class="col-12 col-md-6">
                            <label for="icmsCsosn" class="form-label">ICMS no Simples Nacional (CSOSN)</label>
                            <select id="icmsCsosn" wire:model="icmsCsosn" class="form-select @error('icmsCsosn') is-invalid @enderror">
                                <option value="">Não se aplica</option>
                                @foreach ($csosnOptions as $code => $label)
                                    <option value="{{ $code }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('icmsCsosn') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    @endif
                    @if ($showCst)
                        <div class="col-8 col-md-4">
                            <label for="icmsCst" class="form-label">ICMS no regime normal (CST)</label>
                            <select id="icmsCst" wire:model="icmsCst" class="form-select @error('icmsCst') is-invalid @enderror">
                                <option value="">Não se aplica</option>
                                @foreach ($cstOptions as $code => $label)
                                    <option value="{{ $code }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('icmsCst') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-4 col-md-2"><x-text-field name="icmsRate" label="Alíquota (%)" type="number" step="0.01" min="0" max="100" /></div>
                    @endif

                    <div class="col-12 col-md-6">
                        <label for="pisCst" class="form-label">CST do PIS</label>
                        <select id="pisCst" wire:model="pisCst" class="form-select @error('pisCst') is-invalid @enderror">
                            @foreach ($pisCofinsOptions as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('pisCst') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="cofinsCst" class="form-label">CST da COFINS</label>
                        <select id="cofinsCst" wire:model="cofinsCst" class="form-select @error('cofinsCst') is-invalid @enderror">
                            @foreach ($pisCofinsOptions as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('cofinsCst') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="col-6 col-md-3"><x-text-field name="ibscbsCst" label="CST do IBS/CBS" maxlength="3" inputmode="numeric" hint="Reforma tributária. Opcional." /></div>
                    <div class="col-6 col-md-3"><x-text-field name="ibscbsClass" label="cClassTrib" maxlength="6" inputmode="numeric" hint="Opcional." /></div>
                    <div class="col-12 col-md-6"><x-text-field name="notes" label="Observação" maxlength="255" /></div>
                </div>
                <div class="d-flex gap-2 mt-3">
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Salvar</button>
                    <button type="button" class="btn btn-light" wire:click="$set('showForm', false)">Cancelar</button>
                </div>
            </div>
        </form>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <caption class="visually-hidden">Perfis fiscais</caption>
                <thead><tr><th scope="col">Perfil</th><th scope="col">CFOP</th><th scope="col">ICMS</th><th scope="col">PIS/COFINS</th><th scope="col">Produtos</th><th scope="col">Situação</th>@if ($canConfigure)<th scope="col" class="text-end">Ações</th>@endif</tr></thead>
                <tbody>
                    @forelse ($profiles as $profile)
                        <tr wire:key="profile-{{ $profile->id }}">
                            <td>
                                {{ $profile->name }} @if ($profile->is_default)<span class="badge text-bg-primary">Padrão</span>@endif
                                @if ($profile->notes)<div class="small text-body-secondary">{{ $profile->notes }}</div>@endif
                            </td>
                            <td>{{ $profile->cfop }}</td>
                            <td class="text-nowrap">{{ $profile->icmsSummary() }}</td>
                            <td class="text-nowrap">{{ $profile->pis_cst }} / {{ $profile->cofins_cst }}</td>
                            <td>{{ $profile->products_count }}</td>
                            <td><span @class(['badge', 'text-bg-success' => $profile->is_active, 'text-bg-secondary' => ! $profile->is_active])>{{ $profile->is_active ? 'Ativo' : 'Inativo' }}</span></td>
                            @if ($canConfigure)
                                <td class="text-end text-nowrap">
                                    @unless ($profile->is_default || ! $profile->is_active)
                                        <button type="button" class="btn btn-sm btn-light" wire:click="makeDefault({{ $profile->id }})">Tornar padrão</button>
                                    @endunless
                                    <button type="button" class="btn btn-sm btn-outline-primary" wire:click="edit({{ $profile->id }})">Editar</button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-body-secondary py-4">Nenhum perfil fiscal. {{ $canConfigure ? 'Clique em Novo perfil.' : '' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
