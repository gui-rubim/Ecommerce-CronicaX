<?php

namespace App\Http\Controllers;

use App\Http\Requests\RespostaDoBancoRequest;
use App\Http\Resources\PedidoResource;
use App\Models\Usuario;
use App\Servicos\Pagamentos;
use App\Servicos\Pedidos;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final class PagamentoController
{
    public function __construct(
        private readonly Pagamentos $pagamentos,
        private readonly Pedidos $pedidos,
    ) {}

    public function iniciar(int $pedido, #[CurrentUser] Usuario $usuario): JsonResponse
    {
        return response()->json(new PedidoResource($this->pagamentos->iniciar($usuario->id, $pedido)));
    }

    /** Faz o papel do banco. Pode chegar repetida ou depois de a reserva vencer. */
    public function responder(
        int $pedido,
        int $pagamento,
        RespostaDoBancoRequest $dados,
        #[CurrentUser] Usuario $usuario,
    ): JsonResponse {
        return response()->json(new PedidoResource(
            $this->pagamentos->receberResposta($usuario->id, $pedido, $pagamento, $dados->aprovado()),
        ));
    }

    /** Faz a reserva vencer agora, sem esperar 30 minutos. */
    public function vencer(int $pedido, #[CurrentUser] Usuario $usuario): JsonResponse
    {
        $this->pagamentos->vencerReserva($usuario->id, $pedido);

        return response()->json(new PedidoResource($this->pedidos->obter($usuario->id, $pedido)));
    }
}
