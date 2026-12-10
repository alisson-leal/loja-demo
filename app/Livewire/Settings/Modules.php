<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\HandlesBusinessRules;
use App\Services\FeatureSettingsService;
use App\Support\Features;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Módulos')]
class Modules extends Component
{
    use HandlesBusinessRules;

    public function mount(): void
    {
        Gate::authorize('sistema.modulos');
    }

    public function toggle(string $feature, FeatureSettingsService $settings): void
    {
        Gate::authorize('sistema.modulos');

        $enable = ! Features::enabled($feature);
        $label = Features::catalog()[$feature]['label'] ?? $feature;

        $this->attempt(
            fn () => $settings->set(Auth::user(), $feature, $enable),
            "{$label} ".($enable ? 'ligado.' : 'desligado.'),
        );
    }

    public function render(): View
    {
        $modules = collect(Features::catalog())->map(fn (array $module, string $key) => $module + [
            'key' => $key,
            'enabled' => Features::enabled($key),
            // Só o que foi contratado e se aplica ao segmento pode ser ligado pela tela.
            'locked' => match (true) {
                ! Features::contracted($key) => 'Não incluído no plano. Fale com a DevZero1 para contratar.',
                ! Features::allowedBySegment($key) => 'Não se aplica ao segmento da loja.',
                default => null,
            },
        ]);

        return view('livewire.settings.modules', ['modules' => $modules]);
    }
}
