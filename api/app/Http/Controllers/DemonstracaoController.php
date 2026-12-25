<?php

namespace App\Http\Controllers;

use App\Enums\Papel;
use App\Exceptions\NaoEncontrado;
use App\Http\Requests\EntradaNaDemonstracaoRequest;
use App\Servicos\Contas;
use Illuminate\Http\JsonResponse;

final class DemonstracaoController
{
    use EntraNaConta;

    public function mostrar(): JsonResponse
    {
        return response()->json(['ativa' => $this->ativa()]);
    }

    /** Entra sem cadastro, como cliente ou administrador. */
    public function entrar(EntradaNaDemonstracaoRequest $dados, Contas $contas): JsonResponse
    {
        if (! $this->ativa()) {
            throw new NaoEncontrado('A demonstração está desligada.');
        }
        $papel = Papel::from((string) $dados->string('papel'));

        return $this->entrarComo($contas->obterDeDemonstracao($papel), $contas);
    }

    private function ativa(): bool
    {
        return config('loja.modo_demonstracao') === true;
    }
}
