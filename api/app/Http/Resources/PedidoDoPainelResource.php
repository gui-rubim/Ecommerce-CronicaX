<?php

namespace App\Http\Resources;

use App\Servicos\Contas;
use Illuminate\Http\Request;

final class PedidoDoPainelResource extends PedidoResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        // No painel de demonstração entra qualquer pessoa da internet.
        $visitante = $request->user()?->email === Contas::EMAIL_DO_ADMIN_DE_DEMONSTRACAO;

        return [...$this->resumo(), 'endereco' => $visitante ? null : $this->endereco()];
    }
}
