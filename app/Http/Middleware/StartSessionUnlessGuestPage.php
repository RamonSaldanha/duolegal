<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * O StartSession do grupo web, menos para as páginas abertas ao Google (landing, leis, estudos,
 * questões e sitemaps) pedidas por quem ainda não tem o cookie da sessão. Robôs não guardam
 * cookie, então cada página que visitavam gravava uma linha nova em `sessions` (de mil por dia
 * para 57 mil depois que as páginas públicas abriram, em 08/12/2026). Para esse visitante a
 * página recebe uma sessão em memória, que não vai para o banco nem manda cookie. Quem tem o
 * cookie (entrou, ou passou pelo login) segue com a sessão de sempre.
 */
class StartSessionUnlessGuestPage extends StartSession
{
    /** Nomes das rotas abertas ao Google. */
    public const GUEST_ROUTES = ['home', 'public.*', 'sitemap.*'];

    public function handle($request, Closure $next): Response
    {
        if (! $this->isGuestPage($request)) {
            return parent::handle($request, $next);
        }

        $session = $this->manager->driver('array');
        $session->setId(null);
        $session->start();
        $request->setLaravelSession($session);

        return $next($request);
    }

    private function isGuestPage(Request $request): bool
    {
        return $request->isMethod('GET')
            && ! $request->cookies->has($this->manager->getSessionConfig()['cookie'])
            && $request->route()?->named(self::GUEST_ROUTES);
    }
}
