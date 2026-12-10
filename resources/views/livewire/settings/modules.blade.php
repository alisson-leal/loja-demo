<div>
    <x-flash />

    <p class="text-body-secondary">
        Ligue só os módulos que a loja usa. Um módulo desligado some do menu, das telas e dos perfis de acesso para todos,
        inclusive para o Administrador. As permissões de cada perfil ficam guardadas e voltam a valer se o módulo for religado.
    </p>

    <div class="row g-3">
        @foreach ($modules as $module)
            <div class="col-12 col-md-6" wire:key="module-{{ $module['key'] }}">
                <div class="card h-100">
                    <div class="card-body d-flex flex-column gap-2">
                        <div class="d-flex justify-content-between align-items-start gap-3">
                            <h2 class="h6 mb-0">{{ $module['label'] }}</h2>
                            <span @class(['badge rounded-pill', 'text-bg-success' => $module['enabled'], 'text-bg-secondary' => ! $module['enabled']])>
                                {{ $module['enabled'] ? 'Ligado' : 'Desligado' }}
                            </span>
                        </div>
                        <p class="small text-body-secondary mb-0">{{ $module['description'] }}</p>
                        <div class="mt-auto pt-1">
                            @if ($module['locked'])
                                <p class="small mb-0"><i class="bi bi-lock" aria-hidden="true"></i> {{ $module['locked'] }}</p>
                            @else
                                <button type="button" wire:click="toggle('{{ $module['key'] }}')" wire:loading.attr="disabled"
                                        @class(['btn btn-sm', 'btn-outline-danger' => $module['enabled'], 'btn-primary' => ! $module['enabled']])
                                        @if ($module['enabled']) wire:confirm="Desligar {{ $module['label'] }}? O módulo some do menu para todos os usuários." @endif
                                        aria-label="{{ $module['enabled'] ? 'Desligar' : 'Ligar' }} {{ $module['label'] }}">
                                    {{ $module['enabled'] ? 'Desligar' : 'Ligar' }}
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
