@php
    $icons = ['ok' => 'check-circle-fill text-success', 'aviso' => 'exclamation-triangle-fill text-warning', 'pendente' => 'x-circle-fill text-danger'];
    $labels = ['ok' => 'Pronto', 'aviso' => 'Atenção', 'pendente' => 'Pendente'];
    $percent = $products['total'] > 0 ? (int) floor($products['classified'] / $products['total'] * 100) : 0;
@endphp
<div>
    <x-flash />

    <div @class(['alert', 'alert-success' => $blocking === 0, 'alert-warning' => $blocking > 0]) id="fiscal-summary">
        @if ($blocking === 0)
            <i class="bi bi-check-circle" aria-hidden="true"></i> O cadastro fiscal está completo.
        @else
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            {{ $blocking }} {{ $blocking === 1 ? 'pendência impede' : 'pendências impedem' }} a emissão de NFC-e com valor fiscal. Veja abaixo o que falta.
        @endif
        <div class="small mt-1" id="fiscal-driver">Emissor: <strong>{{ $driverLabel }}</strong>.@if ($simulated) As notas são conferidas como na Secretaria da Fazenda, mas não têm valor fiscal: servem para treinar e testar.@endif</div>
    </div>

    @if ($openDocuments > 0)
        <div class="alert alert-danger d-flex flex-wrap justify-content-between align-items-center gap-2" id="fiscal-open">
            <span><i class="bi bi-exclamation-octagon" aria-hidden="true"></i> {{ $openDocuments }} {{ $openDocuments === 1 ? 'venda está' : 'vendas estão' }} sem NFC-e autorizada.</span>
            <a href="{{ route('fiscal.documents', ['status' => 'abertas']) }}" class="btn btn-sm btn-light">Ver notas</a>
        </div>
    @endif

    <div class="row g-3">
        @foreach ($stores as $item)
            <div class="col-12 col-xl-6" wire:key="store-{{ $item['store']->id }}">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <h2 class="h6 mb-0">{{ $item['store']->name }} @if ($item['store']->is_main)<span class="badge text-bg-primary">Principal</span>@endif</h2>
                            @can('fiscal.configurar')
                                <a href="{{ route('fiscal.store', $item['store']->id) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil" aria-hidden="true"></i> Configurar</a>
                            @endcan
                        </div>
                        <p class="small mb-2" data-nfce="{{ $item['store']->fiscalSettings?->nfce_enabled ? 'on' : 'off' }}">
                            @if ($item['store']->fiscalSettings?->nfce_enabled)
                                <span class="badge text-bg-success">NFC-e ligada</span> nas vendas · {{ $item['store']->fiscalSettings->environmentLabel() }}
                            @else
                                <span class="badge text-bg-secondary">NFC-e desligada</span>
                            @endif
                        </p>
                        <ul class="list-unstyled mb-0 fiscal-checks">
                            @foreach ($item['checks'] as $check)
                                <li class="d-flex gap-2 py-1" data-check="{{ $check['key'] }}" data-status="{{ $check['status'] }}">
                                    <i class="bi bi-{{ $icons[$check['status']] }} flex-shrink-0" aria-hidden="true"></i>
                                    <div style="min-width: 0">
                                        <span class="fw-semibold">{{ $check['label'] }}</span>
                                        <span class="visually-hidden">: {{ $labels[$check['status']] }}.</span>
                                        <div class="small text-body-secondary text-break">{{ $check['detail'] }}</div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endforeach

        <div class="col-12 col-xl-6">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <h2 class="h6 mb-0">Produtos</h2>
                        @can('fiscal.produtos')
                            <a href="{{ route('fiscal.products') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-list-check" aria-hidden="true"></i> Classificar</a>
                        @endcan
                    </div>
                    <p class="mb-1" id="products-progress"><strong>{{ $products['classified'] }}</strong> de <strong>{{ $products['total'] }}</strong> produtos ativos com NCM ({{ $percent }}%).</p>
                    <div class="progress mb-3" role="progressbar" aria-label="Produtos com NCM" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar" style="width: {{ $percent }}%"></div>
                    </div>
                    <ul class="list-unstyled mb-0 fiscal-checks">
                        <li class="d-flex gap-2 py-1" data-check="ncm" data-status="{{ $products['without_ncm'] > 0 ? 'pendente' : 'ok' }}">
                            <i class="bi bi-{{ $icons[$products['without_ncm'] > 0 ? 'pendente' : 'ok'] }}" aria-hidden="true"></i>
                            <div>{{ $products['without_ncm'] }} sem NCM <div class="small text-body-secondary">O NCM é obrigatório em todo item da nota.</div></div>
                        </li>
                        <li class="d-flex gap-2 py-1" data-check="cest" data-status="{{ $products['substitution_without_cest'] > 0 ? 'aviso' : 'ok' }}">
                            <i class="bi bi-{{ $icons[$products['substitution_without_cest'] > 0 ? 'aviso' : 'ok'] }}" aria-hidden="true"></i>
                            <div>{{ $products['substitution_without_cest'] }} com substituição tributária e sem CEST <div class="small text-body-secondary">Confira com o contador se esses produtos precisam de CEST.</div></div>
                        </li>
                        @if ($products['inactive_profile'] > 0)
                            <li class="d-flex gap-2 py-1" data-check="perfil-inativo" data-status="pendente">
                                <i class="bi bi-{{ $icons['pendente'] }}" aria-hidden="true"></i>
                                <div>{{ $products['inactive_profile'] }} com perfil fiscal inativo <div class="small text-body-secondary">Troque o perfil desses produtos ou reative o perfil.</div></div>
                            </li>
                        @endif
                    </ul>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="card h-100">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <h2 class="h6 mb-0">Perfis fiscais</h2>
                        <a href="{{ route('fiscal.profiles') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-sliders" aria-hidden="true"></i> {{ auth()->user()->can('fiscal.configurar') ? 'Gerenciar' : 'Ver' }}</a>
                    </div>
                    <p class="mb-1">{{ $profilesCount }} {{ $profilesCount === 1 ? 'perfil ativo' : 'perfis ativos' }}.</p>
                    <p class="mb-0 small text-body-secondary">
                        @if ($defaultProfile)
                            Padrão: <strong>{{ $defaultProfile->name }}</strong> (CFOP {{ $defaultProfile->cfop }}, {{ $defaultProfile->icmsSummary() }}). Produto sem perfil usa o padrão.
                        @else
                            Nenhum perfil cadastrado. O perfil reúne CFOP, ICMS, PIS e COFINS de um grupo de produtos.
                        @endif
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
