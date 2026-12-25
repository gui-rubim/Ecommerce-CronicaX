<?php

namespace Tests\Integracao;

use App\Enums\StatusPagamento;
use App\Models\Pagamento;
use App\Servicos\Pagamentos;
use Illuminate\Database\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Apoio\Corrida;
use Tests\Apoio\Navegador;

final class PagamentosTest extends TesteComBanco
{
    use CompraPelaApi;

    /**
     * Compra e inicia o pagamento.
     *
     * @param  array<int, int>  $quantidades
     * @return array<string, mixed>
     */
    private function comprarEPagar(Navegador $navegador, array $quantidades): array
    {
        return $this->pagar($navegador, $this->pedir($navegador, $quantidades)->json('id'));
    }

    /** @return array<string, mixed> */
    private function pagar(Navegador $navegador, int $pedidoId): array
    {
        return $navegador->post("/api/pedidos/{$pedidoId}/pagamentos")->assertOk()->json();
    }

    /**
     * @param  array<string, mixed>  $pedido
     * @return array{string, string} situação do pedido e do pagamento depois da resposta do banco
     */
    private function responder(Navegador $navegador, array $pedido, string $resultado): array
    {
        $depois = $navegador->post(
            "/api/pedidos/{$pedido['id']}/pagamentos/{$pedido['pagamento']['id']}/resposta",
            ['resultado' => $resultado],
        )->assertOk();

        return [$depois->json('status'), $depois->json('pagamento.status')];
    }

    /** @param array<string, mixed> $pedido */
    private function vencer(Navegador $navegador, array $pedido): void
    {
        $navegador->post("/api/pedidos/{$pedido['id']}/vencimento")->assertOk()->assertJsonPath('status', 'expirado');
    }

    public function test_recusa_seguida_de_nova_tentativa(): void
    {
        $ana = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 3, preco: 1_000);

        $primeira = $this->comprarEPagar($ana, [$produto->id => 2]);
        $caminho = "/api/pedidos/{$primeira['id']}";
        $this->assertSame([6_900, 6_900], [$primeira['pagamento']['valor_centavos'], $primeira['total_centavos']]);
        $this->assertSame($primeira['pagamento'], $this->pagar($ana, $primeira['id'])['pagamento'], 'reaproveita a cobrança');
        $this->assertSame(['aguardando_pagamento', 'recusado'], $this->responder($ana, $primeira, 'recusado'));
        $this->assertSame(1, $this->quantidadeDe($produto->id), 'a reserva continua valendo');

        $segunda = $this->pagar($ana, $primeira['id']);
        $this->assertSame(['pago', 'aprovado'], $this->responder($ana, $segunda, 'aprovado'));
        $this->assertSame(1, $this->quantidadeDe($produto->id), 'pagar não baixa o estoque outra vez');
        $ana->post("{$caminho}/pagamentos")->assertConflict();
        $ana->post("{$caminho}/cancelamento")->assertConflict();
        $ana->post("{$caminho}/vencimento")->assertConflict();
    }

    public function test_resposta_repetida_ou_contraria_nao_muda_nada(): void
    {
        $ana = $this->cadastrado();
        $pedido = $this->comprarEPagar($ana, [$this->criarProduto(quantidade: 1)->id => 1]);

        foreach (['aprovado', 'aprovado', 'recusado'] as $resultado) {
            $this->assertSame(['pago', 'aprovado'], $this->responder($ana, $pedido, $resultado));
        }
    }

    public function test_pagamento_atrasado_reserva_de_novo_se_houver_estoque(): void
    {
        $ana = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 1);
        $pedido = $this->comprarEPagar($ana, [$produto->id => 1]);
        $this->vencer($ana, $pedido);
        $this->assertSame(1, $this->quantidadeDe($produto->id));

        $this->assertSame(['pago', 'aprovado'], $this->responder($ana, $pedido, 'aprovado'));

        $this->assertSame(0, $this->quantidadeDe($produto->id));
    }

    public function test_pagamento_atrasado_sem_estoque_e_estornado(): void
    {
        $ana = $this->cadastrado();
        $sobra = $this->criarProduto(quantidade: 5);
        $ultima = $this->criarProduto(quantidade: 1);
        $pedido = $this->comprarEPagar($ana, [$sobra->id => 2, $ultima->id => 1]);
        $this->vencer($ana, $pedido);
        $this->pedir($this->cadastrado(), [$ultima->id => 1])->assertCreated();

        $this->assertSame(['expirado', 'estornado'], $this->responder($ana, $pedido, 'aprovado'));

        // O produto que ainda tinha estoque não pode ficar reservado pela metade.
        $this->assertSame([5, 0], [$this->quantidadeDe($sobra->id), $this->quantidadeDe($ultima->id)]);
    }

    public function test_pagamento_aprovado_depois_do_cancelamento_e_estornado(): void
    {
        $ana = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 1);
        $pedido = $this->comprarEPagar($ana, [$produto->id => 1]);
        $ana->post("/api/pedidos/{$pedido['id']}/cancelamento")->assertOk();

        $this->assertSame(['cancelado', 'estornado'], $this->responder($ana, $pedido, 'aprovado'));

        $this->assertSame(1, $this->quantidadeDe($produto->id));
    }

    public function test_ninguem_paga_nem_vence_o_pedido_de_outra_pessoa(): void
    {
        $ana = $this->cadastrado();
        $bia = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 2);
        $daAna = $this->comprarEPagar($ana, [$produto->id => 1]);
        $daBia = $this->comprarEPagar($bia, [$produto->id => 1]);
        $caminho = "/api/pedidos/{$daAna['id']}";
        $resposta = "/pagamentos/{$daAna['pagamento']['id']}/resposta";
        $aprovar = ['resultado' => 'aprovado'];

        $bia->post("{$caminho}/pagamentos")->assertNotFound();
        $bia->post("{$caminho}/vencimento")->assertNotFound();
        $bia->post($caminho.$resposta, $aprovar)->assertNotFound();
        // Pagamento de um pedido não serve para outro.
        $bia->post("/api/pedidos/{$daBia['id']}{$resposta}", $aprovar)->assertNotFound();
        $ana->get($caminho)->assertJsonPath('pagamento.status', 'pendente');
    }

    #[TestWith([StatusPagamento::Pendente])]
    #[TestWith([StatusPagamento::Aprovado])]
    public function test_banco_recusa_cobranca_dupla(StatusPagamento $status): void
    {
        [$usuario] = $this->criarUsuarios(1);
        $pedidoId = $this->comprar($usuario, [$this->criarProduto(quantidade: 1)->id => 1]);
        $cobranca = ['pedido_id' => $pedidoId, 'valor_centavos' => 1, 'status' => $status];
        Pagamento::query()->create($cobranca);

        $this->expectException(UniqueConstraintViolationException::class);

        Pagamento::query()->create($cobranca);
    }

    /** Aprovação, recusa e vencimento do mesmo pedido, todos na mesma largada. */
    public function test_respostas_simultaneas_e_reserva_vencendo_deixam_tudo_coerente(): void
    {
        $ana = $this->cadastrado();
        $produto = $this->criarProduto(quantidade: 1);
        $pedido = $this->comprarEPagar($ana, [$produto->id => 1]);
        $usuario = $this->primeiroUsuario()->id;
        $responder = fn (bool $aprovado) => fn () => app(Pagamentos::class)
            ->receberResposta($usuario, $pedido['id'], $pedido['pagamento']['id'], $aprovado)->id;
        $vencer = fn () => app(Pagamentos::class)->vencerReserva($usuario, $pedido['id']);

        Corrida::disparar(array_merge(...array_fill(0, 4, [$responder(true), $responder(false), $vencer])));

        $final = $ana->get("/api/pedidos/{$pedido['id']}");
        $situacao = $final->json('status').' '.$final->json('pagamento.status');
        $this->assertContains($situacao, ['pago aprovado', 'expirado recusado']);
        $this->assertSame($final->json('status') === 'pago' ? 0 : 1, $this->quantidadeDe($produto->id));
        $this->assertSame(1, Pagamento::query()->count());
    }

    public function test_exige_login(): void
    {
        $this->visitante()->post('/api/pedidos/1/pagamentos')->assertUnauthorized();
    }
}
