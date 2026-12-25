<?php

namespace App\Http\Controllers;

use App\Http\Requests\PedidoRequest;
use App\Http\Resources\PedidoResource;
use App\Models\Usuario;
use App\Servicos\Pedidos;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final class PedidoController
{
    public function __construct(private readonly Pedidos $pedidos) {}

    /** Cria o pedido e reserva o estoque por 30 minutos. */
    public function criar(PedidoRequest $dados, #[CurrentUser] Usuario $usuario): JsonResponse
    {
        $this->pedidos->liberarReservasVencidas();
        $pedido = $this->pedidos->criar(
            $usuario->id,
            (string) $dados->string('chave'),
            $dados->quantidades(),
            $dados->endereco(),
        );

        return response()->json(new PedidoResource($pedido), 201);
    }

    public function listar(#[CurrentUser] Usuario $usuario): JsonResponse
    {
        $this->pedidos->liberarReservasVencidas();

        return response()->json(PedidoResource::collection($this->pedidos->listar($usuario->id)));
    }

    public function obter(int $pedido, #[CurrentUser] Usuario $usuario): JsonResponse
    {
        $this->pedidos->liberarReservasVencidas();

        return response()->json(new PedidoResource($this->pedidos->obter($usuario->id, $pedido)));
    }

    public function cancelar(int $pedido, #[CurrentUser] Usuario $usuario): JsonResponse
    {
        return response()->json(new PedidoResource($this->pedidos->cancelar($usuario->id, $pedido)));
    }
}
