<?php

namespace Tests\Integracao;

use App\Enums\Papel;
use App\Enums\StatusPagamento;
use App\Enums\StatusPedido;
use App\Models\Pedido;
use App\Models\Produto;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\TestWith;

final class PainelTest extends TesteComBanco
{
    /** Um pedido de 2 unidades de um produto que tinha 5. */
    private function criarPedido(): Pedido
    {
        $produto = $this->criarProduto(quantidade: 5, preco: 1_000);
        [$cliente] = $this->criarUsuarios(1);

        return Pedido::query()->findOrFail($this->comprar($cliente, [$produto->id => 2]));
    }

    public function test_toda_rota_do_painel_exige_administrador(): void
    {
        $visitante = $this->visitante();
        $cliente = $this->entrarComo(Papel::Cliente);
        $conferidas = 0;
        foreach (Route::getRoutes()->getRoutes() as $rota) {
            if (! str_starts_with($rota->uri(), 'api/painel')) {
                continue;
            }
            $url = '/'.strtr($rota->uri(), ['{produto}' => '1', '{pedido}' => '1', '{acao}' => 'enviar']);
            $visitante->enviar($rota->methods()[0], $url, [])->assertUnauthorized();
            $cliente->enviar($rota->methods()[0], $url, [])->assertForbidden();
            $conferidas++;
        }

        $this->assertSame(9, $conferidas);
    }

    public function test_cadastra_abastece_altera_e_desativa(): void
    {
        $admin = $this->entrarComo(Papel::Admin);
        $this->criarProduto(categoria: 'audio');
        $novo = ['sku' => 'au-novo', 'nome' => 'Caixa Nova', 'preco_centavos' => 5_000, 'categoria' => 'audio'];

        $produto = $admin->post('/api/painel/produtos', $novo)
            ->assertCreated()
            ->assertJson(['sku' => 'AU-NOVO', 'slug' => 'caixa-nova-au-novo', 'quantidade' => 0])
            ->json();
        $admin->post('/api/painel/produtos', $novo)->assertConflict()->assertJsonPath('codigo', 'sku_em_uso');
        $this->assertSame(2, Produto::query()->count());

        $caminho = "/api/painel/produtos/{$produto['id']}";
        $movimentar = fn (string $tipo, int $variacao, string $motivo) => $admin->post(
            "{$caminho}/movimentacoes",
            ['tipo' => $tipo, 'variacao' => $variacao, 'motivo' => $motivo],
        );
        $movimentar('entrada', 10, 'Compra do fornecedor')->assertCreated()->assertJsonPath('quantidade', 10);
        $movimentar('ajuste', -3, 'Avaria')->assertJsonPath('quantidade', 7);
        $movimentar('ajuste', -8, 'Contagem')->assertConflict();
        $historico = $admin->get("{$caminho}/movimentacoes")->json();
        $this->assertSame([-3, 10], array_column($historico, 'variacao'));
        $this->assertSame(7, $this->quantidadeDe($produto['id']));

        $admin->patch($caminho, ['preco_centavos' => 4_000])
            ->assertJson(['nome' => 'Caixa Nova', 'preco_centavos' => 4_000]);
        $admin->patch($caminho, ['ativo' => false])->assertOk()->assertJsonPath('ativo', false);
        $admin->get($caminho)->assertJsonPath('preco_centavos', 4_000);
        $admin->get("/api/produtos/{$produto['slug']}")->assertNotFound();
        $admin->get('/api/painel/produtos', ['busca' => 'au-novo'])->assertJsonPath('total', 1);
    }

    public function test_quantidade_nao_muda_pela_edicao(): void
    {
        $produto = $this->criarProduto(quantidade: 1);

        $this->entrarComo(Papel::Admin)
            ->patch("/api/painel/produtos/{$produto->id}", ['quantidade' => 50])
            ->assertUnprocessable();

        $this->assertSame(1, $this->quantidadeDe($produto->id));
    }

    #[TestWith([['tipo' => 'entrada', 'variacao' => -1, 'motivo' => 'abc']])]
    #[TestWith([['tipo' => 'ajuste', 'variacao' => 0, 'motivo' => 'abc']])]
    #[TestWith([['tipo' => 'reserva', 'variacao' => 1, 'motivo' => 'abc']])]
    #[TestWith([['tipo' => 'ajuste', 'variacao' => 1, 'motivo' => '']])]
    public function test_movimentacao_invalida(array $dados): void
    {
        $this->entrarComo(Papel::Admin)->post('/api/painel/produtos/1/movimentacoes', $dados)->assertUnprocessable();
    }

    public function test_pedido_segue_a_ordem_das_etapas(): void
    {
        $admin = $this->entrarComo(Papel::Admin);
        $pedido = $this->criarPedido();
        $agir = fn (string $acao) => $admin->post("/api/painel/pedidos/{$pedido->id}/{$acao}")->status();

        $this->assertSame(409, $agir('enviar'), 'não envia sem pagamento');
        $pedido->update(['status' => StatusPedido::Pago]);
        $admin->get('/api/painel/resumo')->assertJson(['pedidos_a_enviar' => 1, 'vendas_centavos' => 6_900]);

        $this->assertSame([409, 200, 409], [$agir('entregar'), $agir('enviar'), $agir('enviar')]);
        $this->assertSame([200, 409], [$agir('entregar'), $agir('cancelar')]);
        $admin->post('/api/painel/pedidos/999/enviar')->assertNotFound();
    }

    public function test_loja_cancela_e_o_estoque_volta(): void
    {
        $admin = $this->entrarComo(Papel::Admin);
        $pedido = $this->criarPedido();
        $produtoId = $admin->get('/api/painel/pedidos')->json('0.itens.0.produto_id');
        $this->assertSame(3, $this->quantidadeDe($produtoId));
        $admin->get('/api/painel/resumo')->assertJsonPath('estoque_baixo.0.quantidade', 3);

        $admin->post("/api/painel/pedidos/{$pedido->id}/cancelar")->assertOk();

        $this->assertSame(5, $this->quantidadeDe($produtoId));
        $admin->get('/api/painel/pedidos', ['status' => 'pago'])->assertExactJson([]);
    }

    public function test_loja_cancela_pedido_pago_e_estorna(): void
    {
        $admin = $this->entrarComo(Papel::Admin);
        $pedido = $this->criarPedido();
        $pedido->update(['status' => StatusPedido::Pago]);
        $pedido->pagamentos()->create(['valor_centavos' => 1, 'status' => StatusPagamento::Aprovado]);
        $caminho = "/api/painel/pedidos/{$pedido->id}/cancelar";

        $admin->post($caminho)
            ->assertJsonPath('status', 'cancelado')
            ->assertJsonPath('pagamento.status', 'estornado')
            ->assertJsonPath('endereco.cidade', 'São Paulo');

        $this->assertSame(5, $this->quantidadeDe($pedido->itens->firstOrFail()->produto_id));
        $admin->post($caminho)->assertConflict();
    }
}
