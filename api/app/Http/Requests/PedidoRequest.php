<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class PedidoRequest extends CarrinhoRequest
{
    private const UFS = [
        'AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MG', 'MS', 'MT', 'PA',
        'PB', 'PE', 'PI', 'PR', 'RJ', 'RN', 'RO', 'RR', 'RS', 'SC', 'SE', 'SP', 'TO',
    ];

    protected array $padroes = ['endereco.complemento' => ''];

    protected array $aparar = [
        'endereco.destinatario', 'endereco.logradouro', 'endereco.numero', 'endereco.complemento',
        'endereco.bairro', 'endereco.cidade',
    ];

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'chave' => ['required', 'string', 'uuid'],
            'endereco' => ['required', 'array'],
            'endereco.destinatario' => ['required', 'string', 'min:2', 'max:120'],
            'endereco.cep' => ['required', 'string', 'regex:/^\d{8}$/D'],
            'endereco.logradouro' => ['required', 'string', 'max:160'],
            'endereco.numero' => ['required', 'string', 'max:20'],
            'endereco.complemento' => ['present', 'string', 'max:80'],
            'endereco.bairro' => ['required', 'string', 'max:80'],
            'endereco.cidade' => ['required', 'string', 'max:80'],
            'endereco.uf' => ['required', 'string', Rule::in(self::UFS)],
        ];
    }

    /** @return array<string, string> */
    public function endereco(): array
    {
        /** @var array<string, string> */
        return $this->validated('endereco');
    }
}
