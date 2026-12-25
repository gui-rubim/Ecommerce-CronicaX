<?php

namespace App\Http\Controllers;

use App\Http\Resources\ContaResource;
use App\Models\Usuario;
use App\Providers\AppServiceProvider;
use App\Servicos\Contas;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Cookie;

trait EntraNaConta
{
    private function entrarComo(Usuario $usuario, Contas $contas, int $status = 200): JsonResponse
    {
        $cookie = Cookie::create(AppServiceProvider::COOKIE)
            ->withValue($contas->abrirSessao($usuario))
            ->withExpires(now()->addDays(Contas::DIAS_DE_SESSAO))
            ->withHttpOnly(true)
            ->withSecure(config('loja.cookie_seguro') === true)
            ->withSameSite(Cookie::SAMESITE_LAX);

        return response()->json(new ContaResource($usuario), $status)->withCookie($cookie);
    }
}
