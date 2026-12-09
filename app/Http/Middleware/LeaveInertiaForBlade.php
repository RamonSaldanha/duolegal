<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * As páginas públicas (landing, /leis, /estudos) são Blade, fora do Inertia. Quando o
 * Inertia pede uma delas (o "Sair", que volta para "/", ou um <Link> do app para /leis),
 * ele recebe HTML comum e o mostra num modal, com a página dentro. Aqui a resposta
 * vira um `Inertia::location`, e o navegador carrega a página inteira.
 */
class LeaveInertiaForBlade
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (
            $request->header('X-Inertia')
            && $request->isMethod('GET')
            && ! $response->headers->has('X-Inertia')
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
        ) {
            return Inertia::location($request->fullUrl());
        }

        return $response;
    }
}
