import { useMutation } from "@tanstack/react-query";

import { api, extrair, type Esquemas } from "./api/cliente";
import { useAtualizarTudo, type Pedido } from "./pedidos";

export type Resultado = Esquemas["Resultado"];

/**
 * O que a tela de pagamento deve mostrar.
 * - `iniciar`: ainda não há cobrança aberta, ou a última foi recusada
 * - `responder`: a cobrança está aberta, esperando o banco
 * - `atrasado`: a reserva venceu com a cobrança aberta, e o banco ainda pode aprovar
 * - `nada`: não há o que pagar
 */
export type EtapaDoPagamento = "iniciar" | "responder" | "atrasado" | "nada";

export function etapaDoPagamento(pedido: Pick<Pedido, "status" | "pagamento">): EtapaDoPagamento {
  const pendente = pedido.pagamento?.status === "pendente";
  if (pedido.status === "aguardando_pagamento") return pendente ? "responder" : "iniciar";
  return pedido.status === "expirado" && pendente ? "atrasado" : "nada";
}

/** Recado sobre a última tentativa de pagamento, quando há algo a dizer. */
export function recadoDoPagamento(pedido: Pick<Pedido, "status" | "pagamento">): string | null {
  switch (pedido.pagamento?.status) {
    case "recusado":
      return pedido.status === "aguardando_pagamento"
        ? "O banco recusou o pagamento. O estoque continua reservado, tente de novo."
        : "O banco recusou o pagamento.";
    case "estornado":
      return pedido.status === "expirado"
        ? "O pagamento chegou depois do prazo e o estoque já tinha acabado. O valor foi devolvido."
        : "O pedido foi cancelado e o valor foi devolvido.";
    default:
      return null;
  }
}

export function useIniciarPagamento(pedidoId: number) {
  const atualizar = useAtualizarTudo();
  return useMutation({
    mutationFn: () =>
      extrair(
        api.POST("/api/pedidos/{pedido_id}/pagamentos", {
          params: { path: { pedido_id: pedidoId } },
        }),
      ),
    onSettled: atualizar,
  });
}

export function useResponderPagamento(pedidoId: number, pagamentoId: number) {
  const atualizar = useAtualizarTudo();
  return useMutation({
    mutationFn: (resultado: Resultado) =>
      extrair(
        api.POST("/api/pedidos/{pedido_id}/pagamentos/{pagamento_id}/resposta", {
          params: { path: { pedido_id: pedidoId, pagamento_id: pagamentoId } },
          body: { resultado },
        }),
      ),
    onSettled: atualizar,
  });
}

export function useVencerReserva(pedidoId: number) {
  const atualizar = useAtualizarTudo();
  return useMutation({
    mutationFn: () =>
      extrair(
        api.POST("/api/pedidos/{pedido_id}/vencimento", {
          params: { path: { pedido_id: pedidoId } },
        }),
      ),
    onSettled: atualizar,
  });
}
