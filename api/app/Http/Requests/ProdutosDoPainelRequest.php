<?php

namespace App\Http\Requests;

final class ProdutosDoPainelRequest extends Dados
{
    protected array $aparar = ['busca'];

    public function rules(): array
    {
        return [
            'busca' => ['string', 'max:80'],
            'pagina' => ['integer', 'between:1,10000'],
        ];
    }
}
