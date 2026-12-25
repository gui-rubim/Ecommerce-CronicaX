<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProdutoResource;
use App\Models\Produto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

trait RespondeProdutos
{
    /**
     * @param  LengthAwarePaginator<int, Produto>  $pagina
     * @param  class-string<ProdutoResource>  $formato
     */
    private function pagina(LengthAwarePaginator $pagina, string $formato): JsonResponse
    {
        return response()->json([
            'itens' => $formato::collection($pagina->items()),
            'total' => $pagina->total(),
            'pagina' => $pagina->currentPage(),
            'paginas' => $pagina->total() === 0 ? 0 : $pagina->lastPage(),
        ]);
    }
}
