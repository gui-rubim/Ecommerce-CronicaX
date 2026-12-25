<?php

namespace App\Http\Resources;

use App\Models\ImagemProduto;
use App\Models\Produto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Produto */
class ProdutoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'slug' => $this->slug,
            'nome' => $this->nome,
            'descricao' => $this->descricao,
            'preco_centavos' => $this->preco_centavos,
            'quantidade' => $this->quantidade,
            'categoria' => new CategoriaResource($this->categoria),
            'imagens' => $this->imagens->map(fn (ImagemProduto $imagem) => [
                'url' => $imagem->url,
                'texto_alternativo' => $imagem->texto_alternativo,
            ]),
        ];
    }
}
