<?php

namespace App\Http\Requests;

use App\Enums\TipoMovimentacao;
use Illuminate\Validation\Rule;

final class MovimentacaoRequest extends Dados
{
    protected array $aparar = ['motivo'];

    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::enum(TipoMovimentacao::class)->only([
                TipoMovimentacao::Entrada, TipoMovimentacao::Ajuste,
            ])],
            // Uma entrada só soma. Um ajuste pode somar ou tirar.
            'variacao' => [
                'required', 'integer:strict', 'not_in:0',
                $this->input('tipo') === 'entrada' ? 'between:1,100000' : 'between:-100000,100000',
            ],
            'motivo' => ['required', 'string', 'min:3', 'max:200'],
        ];
    }
}
