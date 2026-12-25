<?php

namespace App\Http\Middleware;

use App\Enums\Papel;
use App\Exceptions\SemPermissao;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ExigirAdministrador
{
    /** @param Closure(Request): Response $seguir */
    public function handle(Request $requisicao, Closure $seguir): Response
    {
        if ($requisicao->user()?->papel !== Papel::Admin) {
            throw new SemPermissao('Área restrita aos administradores.');
        }

        return $seguir($requisicao);
    }
}
