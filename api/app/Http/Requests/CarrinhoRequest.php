<?php

namespace App\Http\Requests;

class CarrinhoRequest extends Dados
{
    public function rules(): array
    {
        return [
            'itens' => ['required', 'list', 'max:50'],
            'itens.*.produto_id' => ['required', 'integer:strict', 'between:1,2147483647', 'distinct'],
            'itens.*.quantidade' => ['required', 'integer:strict', 'between:1,999'],
        ];
    }

    /** @return array<int, int> id do produto => quantidade */
    public function quantidades(): array
    {
        /** @var list<array{produto_id: int, quantidade: int}> $itens */
        $itens = $this->validated('itens');

        return array_column($itens, 'quantidade', 'produto_id');
    }
}
