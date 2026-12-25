<?php

namespace Tests\Integracao;

use Illuminate\Testing\TestResponse;

final class CarrinhoTest extends TesteComBanco
{
    /** @param list<array{int, int}> $itens */
    private function calcular(array $itens): TestResponse
    {
        return $this->visitante()->post('/api/carrinho', [
            'itens' => array_map(fn (array $item) => ['produto_id' => $item[0], 'quantidade' => $item[1]], $itens),
        ]);
    }

    public function test_calcula_total_com_frete(): void
    {
        $barato = $this->criarProduto(preco: 1_000, quantidade: 5);
        $caro = $this->criarProduto(preco: 198_000, quantidade: 5);

        $this->calcular([[$barato->id, 2]])
            ->assertOk()
            ->assertJson(['frete_centavos' => 4_900, 'total_centavos' => 6_900]);
        $this->calcular([[$barato->id, 2], [$caro->id, 1]])
            ->assertOk()
            ->assertJson(['frete_centavos' => 0, 'total_centavos' => 200_000, 'pode_comprar' => true]);
    }

    public function test_avisa_quando_nao_ha_estoque(): void
    {
        $produto = $this->criarProduto(quantidade: 1);

        $this->calcular([[$produto->id, 2]])
            ->assertJson(['pode_comprar' => false])
            ->assertJsonPath('linhas.0.disponivel', 1);
    }

    public function test_produto_desativado_some(): void
    {
        $inativo = $this->criarProduto(quantidade: 1, ativo: false);

        $this->calcular([[$inativo->id, 1], [999, 1]])->assertExactJson([
            'linhas' => [], 'subtotal_centavos' => 0, 'frete_centavos' => 0, 'total_centavos' => 0,
            'pode_comprar' => false,
        ]);
    }

    public function test_produto_repetido_e_invalido(): void
    {
        $this->calcular([[1, 1], [1, 1]])->assertUnprocessable();
    }
}
