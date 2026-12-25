<?php

namespace App\Http\Middleware;

use App\Servicos\Demonstracao;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ManterDemonstracao
{
    public function __construct(private readonly Demonstracao $demonstracao) {}

    /** @param Closure(Request): Response $seguir */
    public function handle(Request $requisicao, Closure $seguir): Response
    {
        if (config('loja.modo_demonstracao') === true) {
            $this->demonstracao->restaurarSeParada();
        }

        return $seguir($requisicao);
    }
}
