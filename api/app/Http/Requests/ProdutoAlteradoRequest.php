<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

/** Só o que for enviado muda. A quantidade só muda por movimentação. */
final class ProdutoAlteradoRequest extends Dados
{
    protected array $aparar = ['nome', 'descricao'];

    public function rules(): array
    {
        return [
            'nome' => ['nullable', 'string', 'min:2', 'max:160'],
            'descricao' => ['nullable', 'string', 'max:5000'],
            'preco_centavos' => ['nullable', 'integer:strict', 'between:0,100000000'],
            'ativo' => ['nullable', 'boolean:strict'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validador): void {
            foreach (array_keys(array_diff_key($this->all(), $this->rules())) as $campo) {
                $validador->errors()->add((string) $campo, 'Este campo não pode ser alterado por aqui.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function mudancas(): array
    {
        return array_filter($this->validated(), fn (mixed $valor): bool => $valor !== null);
    }
}
