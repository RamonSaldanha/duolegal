<?php

namespace App\Services\Concerns;

use Closure;

/**
 * Guarda um resultado até o fim do pedido HTTP. As páginas públicas pedem a mesma lista (leis,
 * posts, questões) 2 ou 3 vezes, e cada pedido refazia as contas da chave do cache e lia do
 * cache um bloco grande. Fora de uma rota (artisan, testes chamando o serviço direto) não guarda.
 */
trait RemembersPerRequest
{
    protected function perRequest(string $key, Closure $callback): mixed
    {
        $request = request();
        if (! $request->route()) {
            return $callback();
        }

        $key = 'per-request:'.$key;
        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, $callback());
        }

        return $request->attributes->get($key);
    }
}
