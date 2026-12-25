<?php

namespace App\Http\Requests;

final class ProdutoNovoRequest extends Dados
{
    protected array $aparar = ['nome', 'descricao'];

    protected array $padroes = ['descricao' => '', 'imagem_url' => '/fotos/sem-foto.svg'];

    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{2,40}$/D'],
            'nome' => ['required', 'string', 'min:2', 'max:160'],
            'descricao' => ['present', 'string', 'max:5000'],
            'preco_centavos' => ['required', 'integer:strict', 'between:0,100000000'],
            'categoria' => ['required', 'string'],
            'imagem_url' => ['required', 'string', 'max:500', 'regex:~^(https://|/[^/])~'],
        ];
    }

    /** @return array{sku: string, nome: string, descricao: string, preco_centavos: int, categoria: string, imagem_url: string} */
    public function produto(): array
    {
        /** @var array{sku: string, nome: string, descricao: string, preco_centavos: int, categoria: string, imagem_url: string} $dados */
        $dados = $this->validated();
        $dados['sku'] = strtoupper($dados['sku']);

        return $dados;
    }
}
