<?php

namespace Tests\Integracao;

use App\Enums\StatusPedido;
use App\Models\ItemPedido;
use App\Models\Pedido;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

final class PedidosTest extends TesteComBanco
{
    use CompraPelaApi;

    public function test_compra_reserva_o_estoque_e_congela_o_preco(): void
    {
        $ana = $this->cadastrado();
        $monitor = $this->criarProduto('Monitor', quantidade: 5, preco: 100_000);
        $cabo = $this->criarProduto('Cabo', quantidade: 9, preco: 1_000);

        $id = $this->pedir($ana, [$cabo->id => 3, $monitor->id => 1])->assertCreated()->json('id');
        $monitor->update(['preco_centavos' => 999_999]);

        $pedido = $ana->get("/api/pedidos/{$id}")->assertJson([
            'status' => 'aguardando_pagamento', 'subtotal_centavos' => 103_000, 'total_centavos' => 107_900,
        ]);
        $this->assertEqualsWithDelta(1800, $pedido->json('segundos_para_pagar'), 60);
        $this->assertSame([4, 6], [$this->quantidadeDe($monitor->id), $this->quantidadeDe($cabo->id)]);
    }

    public function test_um_item_sem_estoque_nao_mexe_nos_outros(): void
    {
        $tem = $this->criarProduto(quantidade: 5);
        $falta = $this->criarProduto(quantidade: 1);

        $this->pedir($this->cadastrado(), [$tem->id => 2, $falta->id => 2])
            ->assertConflict()
            ->assertJsonPath('codigo', 'estoque_insuficiente');

        $this->assertSame([5, 1], [$this->quantidadeDe($tem->id), $this->quantidadeDe($falta->id)]);
        $this->assertSame(0, $this->contarPedidos());
    }

    public function test_erro_depois_da_baixa_desfaz_tudo(): void
    {
        $ana = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 1);

        // Neste ponto o estoque já foi baixado, mas o pedido ainda não foi confirmado.
        ItemPedido::creating(fn () => throw new RuntimeException('falha proposital'));
        try {
            $this->pedir($ana, [$produto->id => 1])->assertInternalServerError();
        } finally {
            ItemPedido::flushEventListeners();
        }

        $this->assertSame(1, $this->quantidadeDe($produto->id));
        $this->assertSame(0, $this->contarPedidos());
        $this->pedir($ana, [$produto->id => 1])->assertCreated();
    }

    public function test_cancelar_devolve_o_estoque_uma_vez(): void
    {
        $ana = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 2);
        $caminho = "/api/pedidos/{$this->pedir($ana, [$produto->id => 2])->json('id')}/cancelamento";

        $ana->post($caminho)->assertOk()->assertJsonPath('status', 'cancelado');
        $ana->post($caminho)->assertConflict();

        $this->assertSame(2, $this->quantidadeDe($produto->id));
    }

    public function test_reserva_vencida_volta_para_a_vitrine(): void
    {
        $ana = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 1);
        $id = $this->pedir($ana, [$produto->id => 1])->json('id');
        $vitrine = "/api/produtos/{$produto->slug}";

        $this->travel(29)->minutes();
        $ana->get($vitrine)->assertJsonPath('quantidade', 0);

        $this->travel(2)->minutes();
        $ana->get($vitrine)->assertJsonPath('quantidade', 1);
        $ana->get("/api/pedidos/{$id}")->assertJson(['status' => 'expirado', 'segundos_para_pagar' => 0]);
        $this->assertSame(1, $this->quantidadeDe($produto->id));
    }

    public function test_repetir_o_envio_devolve_o_mesmo_pedido(): void
    {
        $ana = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 5);
        $chave = (string) Str::uuid();

        $ids = array_map(
            fn () => $this->pedir($ana, [$produto->id => 1], ['chave' => $chave])->assertCreated()->json('id'),
            range(1, 3),
        );

        $this->assertCount(1, array_unique($ids));
        $this->assertSame(4, $this->quantidadeDe($produto->id));
    }

    public function test_limita_pedidos_sem_pagamento(): void
    {
        $ana = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 10);

        $respostas = array_map(fn () => $this->pedir($ana, [$produto->id => 1])->status(), range(1, 4));

        $this->assertSame([201, 201, 201, 409], $respostas);
        $this->assertSame(3, $this->contarPedidos(StatusPedido::AguardandoPagamento));
    }

    public function test_ninguem_ve_nem_cancela_pedido_de_outra_pessoa(): void
    {
        $ana = $this->cadastrado();
        $bia = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 1);
        $caminho = "/api/pedidos/{$this->pedir($ana, [$produto->id => 1])->json('id')}";

        $bia->get($caminho)->assertNotFound();
        $bia->post("{$caminho}/cancelamento")->assertNotFound();
        $bia->get('/api/pedidos')->assertExactJson([]);
        $this->assertCount(1, $ana->get('/api/pedidos')->json());
        $this->assertSame(StatusPedido::AguardandoPagamento, Pedido::query()->firstOrFail()->status);
    }

    public function test_exige_login(): void
    {
        $this->pedir($this->visitante(), [1 => 1])->assertUnauthorized();
    }

    #[TestWith([['cep' => '123']])]
    #[TestWith([['uf' => 'XX']])]
    #[TestWith([['cidade' => ' ']])]
    public function test_endereco_invalido(array $campo): void
    {
        $this->pedir($this->cadastrado(), [1 => 1], ['endereco' => [...self::ENDERECO, ...$campo]])
            ->assertUnprocessable();
    }
}
