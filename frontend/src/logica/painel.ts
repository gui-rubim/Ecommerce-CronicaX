import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api, extrair, type Esquemas } from "./api/cliente";
import type { Pedido } from "./pedidos";

export type ProdutoDoPainel = Esquemas["ProdutoDoPainel"];
export type Acao = Esquemas["Acao"];

const CANCELAR = { acao: "cancelar", nome: "Cancelar" } as const;

/** O que a loja pode fazer com o pedido em cada situação. */
export const ACOES: Partial<Record<Pedido["status"], { acao: Acao; nome: string }[]>> = {
  aguardando_pagamento: [CANCELAR],
  pago: [
    { acao: "enviar", nome: "Marcar como enviado" },
    { ...CANCELAR, nome: "Cancelar e estornar" },
  ],
  enviado: [{ acao: "entregar", nome: "Marcar como entregue" }],
};

export const NOMES_DAS_MOVIMENTACOES: Record<Esquemas["TipoMovimentacao"], string> = {
  entrada: "Entrada",
  ajuste: "Ajuste",
  reserva: "Reserva de pedido",
  devolucao: "Devolução ao estoque",
};

export function useResumo() {
  return useQuery({
    queryKey: ["painel", "resumo"],
    queryFn: () => extrair(api.GET("/api/painel/resumo")),
    refetchInterval: 30_000,
  });
}

export function useProdutosDoPainel(busca: string, pagina: number) {
  return useQuery({
    queryKey: ["painel", "produtos", busca, pagina],
    queryFn: () =>
      extrair(
        api.GET("/api/painel/produtos", {
          params: { query: { busca: busca || undefined, pagina } },
        }),
      ),
    placeholderData: keepPreviousData,
  });
}

export function useProdutoDoPainel(id: number) {
  return useQuery({
    queryKey: ["painel", "produto", id],
    queryFn: () =>
      extrair(api.GET("/api/painel/produtos/{produto_id}", { params: { path: { produto_id: id } } })),
  });
}

export function useMovimentacoes(id: number) {
  return useQuery({
    queryKey: ["painel", "movimentacoes", id],
    queryFn: () =>
      extrair(
        api.GET("/api/painel/produtos/{produto_id}/movimentacoes", {
          params: { path: { produto_id: id } },
        }),
      ),
  });
}

export function usePedidosDoPainel(status?: Pedido["status"]) {
  return useQuery({
    queryKey: ["painel", "pedidos", status],
    queryFn: () => extrair(api.GET("/api/painel/pedidos", { params: { query: { status } } })),
    refetchInterval: 30_000,
  });
}

/** Uma alteração no painel pode mudar a vitrine também, então tudo é buscado de novo. */
function useAcaoDoPainel<Entrada, Saida>(executar: (entrada: Entrada) => Promise<Saida>) {
  const consultas = useQueryClient();
  return useMutation({ mutationFn: executar, onSettled: () => consultas.invalidateQueries() });
}

export const useCadastrarProduto = () =>
  useAcaoDoPainel((dados: Esquemas["ProdutoNovo"]) =>
    extrair(api.POST("/api/painel/produtos", { body: dados })),
  );

export const useAlterarProduto = (id: number) =>
  useAcaoDoPainel((dados: Esquemas["ProdutoAlterado"]) =>
    extrair(
      api.PATCH("/api/painel/produtos/{produto_id}", {
        params: { path: { produto_id: id } },
        body: dados,
      }),
    ),
  );

export const useMovimentarEstoque = (id: number) =>
  useAcaoDoPainel((dados: Esquemas["MovimentacaoEntrada"]) =>
    extrair(
      api.POST("/api/painel/produtos/{produto_id}/movimentacoes", {
        params: { path: { produto_id: id } },
        body: dados,
      }),
    ),
  );

export const useAvancarPedido = () =>
  useAcaoDoPainel(({ id, acao }: { id: number; acao: Acao }) =>
    extrair(
      api.POST("/api/painel/pedidos/{pedido_id}/{acao}", {
        params: { path: { pedido_id: id, acao } },
      }),
    ),
  );
