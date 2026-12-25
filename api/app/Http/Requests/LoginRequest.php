<?php

namespace App\Http\Requests;

final class LoginRequest extends Dados
{
    protected array $aparar = ['email'];

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:filter', 'max:254'],
            'senha' => ['required', 'string', 'max:128'],
        ];
    }
}
