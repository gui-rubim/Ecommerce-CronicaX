<?php

namespace Tests\Integracao;

use App\Enums\TipoMovimentacao;
use App\Exceptions\EstoqueInsuficiente;
use App\Exceptions\NaoEncontrado;
use App\Models\Produto;
use App\Servicos\Estoque;
use Illuminate\Database\QueryException;

final class EstoqueTest extends TesteComBanco
{
    private function movimentar(int $produtoId, TipoMovimentacao $tipo, int $variacao): int
    {
        return app(Estoque::class)->movimentar($produtoId, $tipo, $variacao);
    }

    public function test_quantidade_e_sempre_a_soma_das_movimentacoes(): void
    {
        $produto = $this->criarProduto(quantidade: 10);

        $this->movimentar($produto->id, TipoMovimentacao::Ajuste, -3);
        $nova = $this->movimentar($produto->id, TipoMovimentacao::Entrada, 5);

        $this->assertSame(12, $nova);
        $this->assertSame(12, $this->quantidadeDe($produto->id));
    }

    public function test_ajuste_que_deixaria_negativo_e_recusado_sem_deixar_rastro(): void
    {
        $produto = $this->criarProduto(quantidade: 2);

        try {
            $this->movimentar($produto->id, TipoMovimentacao::Ajuste, -3);
            $this->fail('o ajuste não podia passar');
        } catch (EstoqueInsuficiente) {
            $this->assertSame(2, $this->quantidadeDe($produto->id));
        }
    }

    public function test_produto_inexistente(): void
    {
        $this->expectException(NaoEncontrado::class);

        $this->movimentar(999, TipoMovimentacao::Entrada, 1);
    }

    public function test_o_banco_recusa_quantidade_negativa_mesmo_sem_passar_pelo_servico(): void
    {
        $produto = $this->criarProduto(quantidade: 1);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('quantidade_nao_negativa');

        Produto::query()->whereKey($produto->id)->update(['quantidade' => -1]);
    }
}
