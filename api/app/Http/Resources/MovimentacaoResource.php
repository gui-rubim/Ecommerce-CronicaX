<?php

namespace App\Http\Resources;

use App\Models\MovimentacaoEstoque;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MovimentacaoEstoque */
final class MovimentacaoResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tipo' => $this->tipo,
            'variacao' => $this->variacao,
            'motivo' => $this->motivo,
            'pedido_id' => $this->pedido_id,
            'criado_em' => $this->criado_em,
        ];
    }
}
