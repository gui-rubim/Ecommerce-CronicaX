<?php

namespace App\Http\Controllers;

use App\Enums\Ordem;
use App\Http\Requests\ProdutosRequest;
use App\Http\Resources\CategoriaResource;
use App\Http\Resources\ProdutoResource;
use App\Servicos\Catalogo;
use App\Servicos\Pedidos;
use Illuminate\Http\JsonResponse;

final class CatalogoController
{
    use RespondeProdutos;

    public function __construct(
        private readonly Catalogo $catalogo,
        private readonly Pedidos $pedidos,
    ) {}

    public function categorias(): JsonResponse
    {
        return response()->json(CategoriaResource::collection($this->catalogo->categorias()));
    }

    public function produtos(ProdutosRequest $filtros): JsonResponse
    {
        $this->pedidos->liberarReservasVencidas();
        $pagina = $this->catalogo->produtos(
            busca: $filtros->validated('busca'),
            categoria: $filtros->validated('categoria'),
            ordem: $filtros->enum('ordem', Ordem::class) ?? Ordem::Novidades,
            pagina: $filtros->integer('pagina', 1),
            porPagina: $filtros->integer('por_pagina', 12),
        );

        return $this->pagina($pagina, ProdutoResource::class);
    }

    public function produto(string $slug): JsonResponse
    {
        $this->pedidos->liberarReservasVencidas();

        return response()->json(new ProdutoResource($this->catalogo->produto($slug)));
    }
}
