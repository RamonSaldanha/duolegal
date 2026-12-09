<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Volta à página pública depois de entrar ou criar a conta.
 *
 * O convite do limite de leitura (e o "Entrar" das páginas públicas) leva
 * `?voltar=/estudos/...` para o login e o cadastro. O caminho fica na sessão
 * por uma hora, então passa de uma tela para a outra ("Já tenho conta",
 * "Criar conta") sem se perder. Só aceita caminho do próprio site.
 */
class AuthReturn
{
    private const KEY = 'auth.voltar';

    private const TTL = 3600;

    /** Guarda o `?voltar` da tela de login ou de cadastro, se for válido. */
    public static function remember(Request $request): void
    {
        $path = self::clean($request->query('voltar'));

        if ($path !== null) {
            $request->session()->put(self::KEY, ['path' => $path, 'at' => time()]);
        }
    }

    /** Tira da sessão e devolve o caminho, se ainda vale. */
    public static function pull(Request $request): ?string
    {
        $saved = $request->session()->pull(self::KEY);

        if (! is_array($saved) || time() - ($saved['at'] ?? 0) > self::TTL) {
            return null;
        }

        return self::clean($saved['path'] ?? null);
    }

    /** Só caminho relativo do site: nada de `//outro.com`, `/\outro.com` ou esquema. */
    public static function clean(mixed $path): ?string
    {
        if (! is_string($path) || strlen($path) > 500) {
            return null;
        }

        if (! preg_match('#^/(?![/\\\\])[^\s\\\\]*$#', $path)) {
            return null;
        }

        return $path;
    }

    /** O caminho da página atual, para pôr no `?voltar` (com a âncora, se houver). */
    public static function here(Request $request, string $anchor = ''): string
    {
        return '/'.ltrim($request->path(), '/').($anchor !== '' ? '#'.$anchor : '');
    }
}
