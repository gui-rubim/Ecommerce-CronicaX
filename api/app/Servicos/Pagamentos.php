<?php

namespace App\Servicos;

use App\Enums\StatusPagamento;
use App\Enums\StatusPedido;
use App\Exceptions\EstoqueInsuficiente;
use App\Exceptions\NaoEncontrado;
use App\Exceptions\PedidoNaoPermiteAcao;
use App\Models\Pagamento;
use App\Models\Pedido;
use Illuminate\Support\Facades\DB;

/**
 * Pagamento simulado, com as mesmas regras que um provedor real exigiria.
 *
 * Iniciar o pagamento e receber a resposta do banco são passos separados, porque na vida
 * real a resposta chega depois, pode chegar duas vezes e pode chegar tarde demais.
 *
 * A trava é sempre no pedido, antes de olhar o pagamento.
 */
final class Pagamentos
{
    public function __construct(private readonly Pedidos $pedidos) {}

    /** Abre uma cobrança. Se já houver uma esperando resposta, usa a mesma. */
    public function iniciar(int $usuarioId, int $pedidoId): Pedido
    {
        return DB::transaction(function () use ($usuarioId, $pedidoId): Pedido {
            $pedido = $this->travarPedido($usuarioId, $pedidoId);
            if ($pedido->status !== StatusPedido::AguardandoPagamento || $pedido->reserva_expira_em <= now()) {
                throw new PedidoNaoPermiteAcao('Este pedido não está aguardando pagamento.');
            }
            if ($pedido->pagamentos()->where('status', StatusPagamento::Pendente)->doesntExist()) {
                $pedido->pagamentos()->create([
                    'status' => StatusPagamento::Pendente,
                    'valor_centavos' => $pedido->total_centavos,
                ]);
            }

            return $pedido;
        }, Pedidos::TENTATIVAS);
    }

    /** Aplica a resposta do banco. Resposta repetida não muda nada: vale a primeira. */
    public function receberResposta(int $usuarioId, int $pedidoId, int $pagamentoId, bool $aprovado): Pedido
    {
        return DB::transaction(function () use ($usuarioId, $pedidoId, $pagamentoId, $aprovado): Pedido {
            $pedido = $this->travarPedido($usuarioId, $pedidoId);
            $pagamento = Pagamento::query()->where('pedido_id', $pedidoId)->find($pagamentoId)
                ?? throw new NaoEncontrado('Pagamento não encontrado.');
            if ($pagamento->status !== StatusPagamento::Pendente) {
                return $pedido;
            }

            if (! $aprovado) {
                $pagamento->update(['status' => StatusPagamento::Recusado]);
            } elseif ($this->garantirEstoque($pedido)) {
                $pagamento->update(['status' => StatusPagamento::Aprovado]);
                $pedido->update(['status' => StatusPedido::Pago]);
            } else {
                // O dinheiro entrou, mas não há o que entregar.
                $pagamento->update(['status' => StatusPagamento::Estornado]);
            }

            return $pedido;
        }, Pedidos::TENTATIVAS);
    }

    /** Adianta o relógio da reserva, para ver o que acontece sem esperar 30 minutos. */
    public function vencerReserva(int $usuarioId, int $pedidoId): void
    {
        DB::transaction(function () use ($usuarioId, $pedidoId): void {
            $pedido = $this->travarPedido($usuarioId, $pedidoId);
            if ($pedido->status !== StatusPedido::AguardandoPagamento) {
                throw new PedidoNaoPermiteAcao('Este pedido não está aguardando pagamento.');
            }
            $pedido->update(['reserva_expira_em' => now()]);
        }, Pedidos::TENTATIVAS);
        $this->pedidos->liberarReservasVencidas();
    }

    /** Quem chama precisa ter acabado de cancelar o pedido, na mesma transação. */
    public function estornar(int $pedidoId): void
    {
        Pagamento::query()
            ->where('pedido_id', $pedidoId)
            ->where('status', StatusPagamento::Aprovado)
            ->update(['status' => StatusPagamento::Estornado]);
    }

    private function travarPedido(int $usuarioId, int $pedidoId): Pedido
    {
        return Pedido::query()->where('usuario_id', $usuarioId)->lockForUpdate()->find($pedidoId)
            ?? throw new NaoEncontrado('Pedido não encontrado.');
    }

    private function garantirEstoque(Pedido $pedido): bool
    {
        if ($pedido->status === StatusPedido::AguardandoPagamento) {
            return true;
        }
        if ($pedido->status !== StatusPedido::Expirado) {
            return false;
        }
        try {
            // Se faltar um item, os que já tinham sido reservados nesta tentativa voltam.
            $this->pedidos->reservarDeNovo($pedido->id);
        } catch (EstoqueInsuficiente) {
            return false;
        }

        return true;
    }
}
