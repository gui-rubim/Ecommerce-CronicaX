<?php

namespace Tests\Integracao;

use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Apoio\Navegador;

trait CompraPelaApi
{
    /**
     * @param  array<int, int>  $quantidades  id do produto => quantidade
     * @param  array<string, mixed>  $extra
     */
    protected function pedir(Navegador $navegador, array $quantidades, array $extra = []): TestResponse
    {
        $itens = [];
        foreach ($quantidades as $id => $quantidade) {
            $itens[] = ['produto_id' => $id, 'quantidade' => $quantidade];
        }

        return $navegador->post('/api/pedidos', [
            'chave' => (string) Str::uuid(),
            'itens' => $itens,
            'endereco' => self::ENDERECO,
            ...$extra,
        ]);
    }
}
