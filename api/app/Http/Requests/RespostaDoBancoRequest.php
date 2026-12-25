<?php

namespace App\Http\Requests;

final class RespostaDoBancoRequest extends Dados
{
    public function rules(): array
    {
        return ['resultado' => ['required', 'string', 'in:aprovado,recusado']];
    }

    public function aprovado(): bool
    {
        return $this->validated('resultado') === 'aprovado';
    }
}
