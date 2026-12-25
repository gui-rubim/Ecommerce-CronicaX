<?php

namespace App\Http\Requests;

final class CadastroRequest extends Dados
{
    protected array $aparar = ['nome', 'email'];

    public function rules(): array
    {
        return [
            'nome' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:filter', 'max:254'],
            'senha' => ['required', 'string', 'min:8', 'max:128'],
        ];
    }
}
