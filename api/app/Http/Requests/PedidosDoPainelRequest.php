<?php

namespace App\Http\Requests;

use App\Enums\StatusPedido;
use Illuminate\Validation\Rule;

final class PedidosDoPainelRequest extends Dados
{
    public function rules(): array
    {
        return ['status' => [Rule::enum(StatusPedido::class)]];
    }
}
