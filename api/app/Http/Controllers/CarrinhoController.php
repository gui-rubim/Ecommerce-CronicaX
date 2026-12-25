<?php

namespace App\Http\Controllers;

use App\Http\Requests\CarrinhoRequest;
use App\Servicos\Carrinho;
use App\Servicos\Pedidos;
use Illuminate\Http\JsonResponse;

final class CarrinhoController
{
    /** Só calcula. Nada é reservado até o pedido ser criado. */
    public function __invoke(CarrinhoRequest $dados, Carrinho $carrinho, Pedidos $pedidos): JsonResponse
    {
        $pedidos->liberarReservasVencidas();

        return response()->json($carrinho->calcular($dados->quantidades()));
    }
}
