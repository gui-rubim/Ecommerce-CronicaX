<?php

namespace App\Http\Middleware;

use App\Exceptions\OrigemInvalida;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Impede que outro site altere dados usando o cookie de quem está logado aqui. */
final class RecusarOutrosSites
{
    /** @param Closure(Request): Response $seguir */
    public function handle(Request $requisicao, Closure $seguir): Response
    {
        $origem = $requisicao->headers->get('origin');
        if ($origem && ! $requisicao->isMethodSafe()) {
            $semProtocolo = preg_replace('~^https?://~', '', $origem);
            if ($semProtocolo !== $requisicao->headers->get('host')) {
                throw new OrigemInvalida('Origem não permitida.');
            }
        }

        return $seguir($requisicao);
    }
}
