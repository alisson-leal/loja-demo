<?php

namespace App\Http\Middleware;

use App\Support\Features;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Rota de módulo opcional: responde 403 quando o módulo está desligado na instalação. */
class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(Features::enabled($feature), 403, 'Este recurso não está disponível nesta instalação.');

        return $next($request);
    }
}
