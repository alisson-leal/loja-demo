<?php

namespace App\Providers;

use App\Listeners\RecordAuthActivity;
use App\Models\User;
use App\Services\FeatureSettingsService;
use App\Services\Fiscal\NfceGateway;
use App\Services\Fiscal\SimulatedGateway;
use App\Support\Features;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use Spatie\Permission\PermissionRegistrar;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Uma instância por requisição: a escolha dos módulos é lida uma vez e reaproveitada.
        $this->app->scoped(FeatureSettingsService::class);

        // Serviço que transmite a NFC-e; novos serviços entram neste match.
        $this->app->bind(NfceGateway::class, fn () => match (config('loja.fiscal.nfce_driver')) {
            SimulatedGateway::NAME => new SimulatedGateway,
            default => throw new InvalidArgumentException('Emissor de NFC-e desconhecido em NFCE_EMISSOR: '.config('loja.fiscal.nfce_driver')),
        });
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Na demonstração os e-mails dos clientes fictícios nunca saem do servidor.
        if (config('loja.demo.enabled')) {
            config(['mail.default' => 'log']);
        }

        if ($proxies = config('loja.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : explode(',', $proxies));
        }

        if ($this->app->isProduction() && config('loja.force_https')) {
            URL::forceScheme('https');
        }

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // Ordem importa: módulo desligado nega para todos; depois o Administrador tem
        // acesso total; por fim, as permissões de cada perfil (spatie).
        Gate::before(fn ($user, string $ability) => Features::blocks($ability) ? false : null);
        Gate::before(fn (User $user) => $user->isAdministrator() ? true : null);
        app(PermissionRegistrar::class)->registerPermissions(app(GateContract::class));

        Event::subscribe(RecordAuthActivity::class);

        ResetPassword::toMailUsing(function (User $user, string $token) {
            $url = route('password.reset', ['token' => $token, 'email' => $user->email]);

            return (new MailMessage)
                ->subject('Redefinição de senha - '.config('app.name'))
                ->greeting("Olá, {$user->name}!")
                ->line('Recebemos um pedido para redefinir a senha da sua conta.')
                ->action('Redefinir senha', $url)
                ->line('Este link expira em '.config('auth.passwords.users.expire').' minutos.')
                ->line('Se você não fez este pedido, ignore este e-mail.')
                ->salutation('Equipe '.config('app.name'));
        });
    }
}
