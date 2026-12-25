<?php

namespace App\Http\Requests;

use App\Enums\Ordem;
use Illuminate\Validation\Rule;

final class ProdutosRequest extends Dados
{
    protected array $aparar = ['busca'];

    public function rules(): array
    {
        return [
            'busca' => ['string', 'max:80'],
            'categoria' => ['string', 'max:80'],
            'ordem' => [Rule::enum(Ordem::class)],
            'pagina' => ['integer', 'between:1,10000'],
            'por_pagina' => ['integer', 'between:1,48'],
        ];
    }
}
