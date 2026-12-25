<?php

namespace Tests\Integracao;

use App\Enums\StatusPedido;
use App\Exceptions\EstoqueInsuficiente;
use App\Exceptions\PedidoNaoPermiteAcao;
use App\Models\Pedido;
use App\Models\Produto;
use App\Servicos\Pedidos;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Apoio\Corrida;

/**
 * O motivo de o projeto existir: várias pessoas disputando o mesmo estoque.
 *
 * Cada comprador usa a própria conexão com o MariaDB, como na vida real.
 */
final class ConcorrenciaTest extends TesteComBanco
{
    use CompraPelaApi;

    /** Ler, conferir no PHP e só depois gravar. É o erro que o projeto evita. */
    public function test_o_problema_versao_ingenua_vende_a_mesma_unidade_duas_vezes(): void
    {
        $id = $this->criarProduto(quantidade: 1)->id;
        $comprarIngenuo = fn (Closure $esperarOOutroLer) => DB::transaction(function () use ($id, $esperarOOutroLer): bool {
            $produto = Produto::query()->findOrFail($id);
            $esperarOOutroLer();
            if ($produto->quantidade < 1) {
                return false;
            }

            return $produto->update(['quantidade' => $produto->quantidade - 1]);
        });

        $this->assertSame([true, true], Corrida::disparar([$comprarIngenuo, $comprarIngenuo]), 'vendeu 2 tendo só 1');
    }

    /** Pela API, do jeito que o site faz. */
    public function test_ultima_unidade_tem_um_comprador_so(): void
    {
        $produto = $this->criarProduto('iPhone', quantidade: 1);
        $pessoas = [$this->cadastrado(), $this->cadastrado()];

        $respostas = Corrida::disparar(array_map(
            fn ($pessoa) => fn () => $this->pedir($pessoa, [$produto->id => 1])->status(),
            $pessoas,
        ));

        $this->assertEqualsCanonicalizing([201, 409], $respostas);
        $this->assertSame(0, $this->quantidadeDe($produto->id));
        $this->assertSame(1, $this->contarPedidos());
    }

    /** Ordem forçada: a primeira compra baixa o estoque e fica com a transação aberta. */
    public function test_segunda_compra_espera_a_primeira_terminar(): void
    {
        $id = $this->criarProduto(quantidade: 1)->id;
        [$ana, $bia] = $this->criarUsuarios(2);

        DB::beginTransaction();
        $this->comprar($ana, [$id => 1]);
        $segunda = new Corrida([fn () => $this->comprar($bia, [$id => 1])]);
        $this->esperarPorTrava();
        DB::commit();

        $this->assertInstanceOf(EstoqueInsuficiente::class, $segunda->resultados()[0]);
        $this->assertSame(0, $this->quantidadeDe($id));
        $this->assertSame(1, $this->contarPedidos());
    }

    private function esperarPorTrava(): void
    {
        $limite = microtime(true) + 10;
        while (microtime(true) < $limite) {
            $esperando = DB::selectOne("SHOW GLOBAL STATUS LIKE 'Innodb_row_lock_current_waits'");
            if ((int) $esperando->Value > 0) {
                return;
            }
            usleep(10_000);
        }
        $this->fail('a segunda compra não ficou esperando a primeira');
    }

    public function test_cinquenta_compradores_para_dez_unidades(): void
    {
        $id = $this->criarProduto(quantidade: 10)->id;

        $resultados = Corrida::disparar(array_map(
            fn (int $comprador) => fn () => $this->comprar($comprador, [$id => 1]),
            $this->criarUsuarios(50),
        ));

        $recusas = array_filter($resultados, fn (mixed $resultado) => $resultado instanceof EstoqueInsuficiente);
        $this->assertCount(10, array_filter($resultados, is_int(...)));
        $this->assertCount(40, $recusas);
        $this->assertSame(0, $this->quantidadeDe($id));
        $this->assertSame(10, $this->contarPedidos());
    }

    public function test_produtos_em_ordem_trocada_nao_travam_um_ao_outro(): void
    {
        $a = $this->criarProduto(quantidade: 100)->id;
        $b = $this->criarProduto(quantidade: 100)->id;
        $acoes = [];
        foreach ($this->criarUsuarios(40) as $indice => $comprador) {
            $carrinho = $indice % 2 ? [$a => 1, $b => 1] : [$b => 1, $a => 1];
            $acoes[] = fn () => $this->comprar($comprador, $carrinho);
        }

        // Uma trava cruzada apareceria aqui como erro do banco e derrubaria o teste.
        $resultados = Corrida::disparar($acoes);

        $this->assertContainsOnlyInt($resultados);
        $this->assertSame([60, 60], [$this->quantidadeDe($a), $this->quantidadeDe($b)]);
    }

    public function test_clique_duplo_cria_um_pedido_so(): void
    {
        $id = $this->criarProduto(quantidade: 10)->id;
        [$ana] = $this->criarUsuarios(1);
        $chave = (string) Str::uuid();

        $ids = Corrida::disparar(array_fill(0, 5, fn () => $this->comprar($ana, [$id => 1], $chave)));

        $this->assertCount(1, array_unique($ids));
        $this->assertSame(9, $this->quantidadeDe($id));
    }

    public function test_cancelar_e_expirar_juntos_devolve_o_estoque_uma_vez(): void
    {
        $id = $this->criarProduto(quantidade: 3)->id;
        [$ana] = $this->criarUsuarios(1);
        $pedidoId = $this->comprar($ana, [$id => 3]);
        Pedido::query()->update(['reserva_expira_em' => now()->subDay()]);

        $cancelar = function () use ($ana, $pedidoId): int {
            app(Pedidos::class)->cancelar($ana, $pedidoId);

            return 1;
        };
        $expirar = fn (): int => app(Pedidos::class)->liberarReservasVencidas();
        $resultados = Corrida::disparar(array_merge(...array_fill(0, 5, [$cancelar, $expirar])));

        $encerramentos = array_filter($resultados, is_int(...));
        $this->assertSame(1, array_sum($encerramentos));
        $this->assertContainsOnlyInstancesOf(PedidoNaoPermiteAcao::class, array_diff_key($resultados, $encerramentos));
        $this->assertSame(3, $this->quantidadeDe($id));
        $this->assertSame(0, $this->contarPedidos(StatusPedido::AguardandoPagamento));
    }
}
