<?php

namespace App\Http\Controllers;

use App\Http\Requests\CadastroRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\ContaResource;
use App\Providers\AppServiceProvider;
use App\Servicos\Contas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ContaController
{
    use EntraNaConta;

    public function __construct(private readonly Contas $contas) {}

    public function mostrar(Request $requisicao): JsonResponse
    {
        return response()->json(new ContaResource($requisicao->user()));
    }

    /** Cria a conta e já entra nela. */
    public function criar(CadastroRequest $dados): JsonResponse
    {
        $usuario = $this->contas->criar(
            (string) $dados->string('nome'),
            (string) $dados->string('email'),
            (string) $dados->string('senha'),
        );

        return $this->entrarComo($usuario, $this->contas, 201);
    }

    public function entrar(LoginRequest $dados): JsonResponse
    {
        $usuario = $this->contas->autenticar(
            (string) $dados->string('email'),
            (string) $dados->string('senha'),
            (string) $dados->ip(),
        );

        return $this->entrarComo($usuario, $this->contas);
    }

    public function sair(Request $requisicao): Response
    {
        $token = $requisicao->cookie(AppServiceProvider::COOKIE);
        if (is_string($token)) {
            $this->contas->fecharSessao($token);
        }

        return response()->noContent()->withoutCookie(AppServiceProvider::COOKIE);
    }
}
