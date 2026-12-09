@php use App\Support\Money; @endphp
<div>
    <x-flash />

    <div class="card mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="search" class="form-label">Buscar</label>
                    <input id="search" type="search" class="form-control" placeholder="Nº da nota, nº da venda ou chave" wire:model.live.debounce.400ms="search">
                </div>
                <div class="col-6 col-md-4">
                    <label for="status" class="form-label">Situação</label>
                    <select id="status" class="form-select" wire:model.live="status">
                        <option value="">Todas</option>
                        <option value="abertas">Sem autorização ({{ $counts['abertas'] }})</option>
                        <option value="inutilizar">Números a inutilizar ({{ $counts['inutilizar'] }})</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4">
                    <label for="storeId" class="form-label">Loja</label>
                    <select id="storeId" class="form-select" wire:model.live="storeId">
                        <option value="">Todas</option>
                        @foreach ($stores as $store)
                            <option value="{{ $store->id }}">{{ $store->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    @if ($voidingId)
        <form wire:submit="void" class="card mb-3 border-warning" novalidate id="void-form">
            <div class="card-body">
                <h2 class="h6">Inutilizar número</h2>
                <p class="small text-body-secondary">O número foi reservado para uma venda que acabou cancelada sem nota. A inutilização avisa a Secretaria da Fazenda de que ele não será usado.</p>
                <x-text-field name="voidReason" label="Justificativa" required maxlength="255" hint="Pelo menos 15 caracteres. Ex.: venda cancelada antes da emissão da nota." />
                <div class="d-flex gap-2 mt-3">
                    <button type="submit" class="btn btn-warning" wire:loading.attr="disabled">Inutilizar</button>
                    <button type="button" class="btn btn-light" wire:click="$set('voidingId', null)">Voltar</button>
                </div>
            </div>
        </form>
    @endif

    <div class="card">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">Nota</th>
                        <th scope="col">Venda</th>
                        <th scope="col" class="d-none d-md-table-cell">Loja</th>
                        <th scope="col" class="d-none d-sm-table-cell">Data</th>
                        <th scope="col" class="text-end">Valor</th>
                        <th scope="col">Situação</th>
                        <th scope="col" class="text-end"><span class="visually-hidden">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($documents as $document)
                        <tr wire:key="doc-{{ $document->id }}">
                            <td class="text-nowrap">{{ $document->formattedNumber() }}<div class="small text-body-secondary">série {{ $document->series }}@if ($document->isHomologation()) · teste @endif</div></td>
                            <td>
                                @if ($document->sale->isVisibleTo(auth()->user()))
                                    <a href="{{ route('sales.show', $document->sale_id) }}">#{{ $document->sale->number() }}</a>
                                @else
                                    #{{ $document->sale->number() }}
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell">{{ $document->store->name }}</td>
                            <td class="d-none d-sm-table-cell text-nowrap">{{ ($document->authorized_at ?? $document->created_at)->format('d/m/Y H:i') }}</td>
                            <td class="text-end text-nowrap">{{ Money::format($document->total_cents / 100) }}</td>
                            <td style="min-width: 9rem">
                                <span class="badge text-bg-{{ $document->statusColor() }}">{{ $document->statusLabel() }}</span>
                                @if ($document->needsVoiding()) <span class="badge text-bg-warning">inutilizar</span> @endif
                                @if ($document->error_message && $document->isOpen())
                                    <div class="small text-danger text-break mt-1">{{ $document->error_code ? $document->error_code.' - ' : '' }}{{ \Illuminate\Support\Str::limit($document->error_message, 160) }}</div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @if (in_array($document->status, [\App\Models\FiscalDocument::AUTHORIZED, \App\Models\FiscalDocument::CANCELLED], true))
                                    <a href="{{ route('fiscal.danfe', $document->id) }}" target="_blank" rel="noopener" class="btn btn-sm btn-light" aria-label="Imprimir NFC-e {{ $document->formattedNumber() }}"><i class="bi bi-printer" aria-hidden="true"></i></a>
                                @endif
                                @if ($document->isOpen() && $document->sale->status === \App\Models\Sale::COMPLETED)
                                    @can('fiscal.emitir')
                                        <button type="button" class="btn btn-sm btn-primary" wire:click="retry({{ $document->id }})" wire:loading.attr="disabled" wire:target="retry">Emitir de novo</button>
                                    @endcan
                                @endif
                                @if ($document->needsVoiding())
                                    @can('fiscal.configurar')
                                        <button type="button" class="btn btn-sm btn-outline-warning" wire:click="startVoid({{ $document->id }})">Inutilizar</button>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-body-secondary py-4">Nenhuma nota encontrada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $documents->links() }}</div>
</div>
