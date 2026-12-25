<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

final class ProdutoDoPainelResource extends ProdutoResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'ativo' => $this->ativo];
    }
}
