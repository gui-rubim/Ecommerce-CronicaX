import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useEffect, useRef, useState } from "react";

import { api, extrair, type Esquemas } from "./api/cliente";
import { carrinho } from "./carrinho";
import type { Endereco } from "./endereco";

export type Pedido = Esquemas["PedidoSaida"];

export const NOMES_DO_STATUS: Record<Pedido["status"], string> = {
  aguardando_pagamento: "Aguardando pagamento",
  pago: "Pago",
  enviado: "Enviado",
  entregue: "Entregue",
  cancelado: "Cancelado",
  expirado: "Reserva expirada",
};

export function usePedidos() {
  return useQuery({ queryKey: ["pedidos"], queryFn: () => extrair(api.GET("/api/pedidos")) });
}

export function usePedido(id: number) {
  return useQuery({
    queryKey: ["pedidos", id],
    queryFn: () =>
      extrair(api.GET("/api/pedidos/{pedido_id}", { params: { path: { pedido_id: id } } })),
    // Enquanto espera o pagamento, acompanha a mudança de situação.
    refetchInterval: (consulta) =>
      consulta.state.data?.status === "aguardando_pagamento" ? 5_000 : false,
  });
}

/** Tudo o que depende do estoque ou da lista de pedidos precisa ser buscado de novo. */
export function useAtualizarTudo() {
  const consultas = useQueryClient();
  return () => {
    for (const chave of ["pedidos", "produtos", "produto", "carrinho"]) {
      void consultas.invalidateQueries({ queryKey: [chave] });
    }
  };
}

export function useCriarPedido() {
  const atualizar = useAtualizarTudo();
  // A mesma chave acompanha todas as tentativas desta tela. Se a resposta se perder
  // e a pessoa clicar de novo, a API devolve o pedido que já existe.
  const chave = useRef<string>(undefined);
  return useMutation({
    mutationFn: (endereco: Endereco) => {
      chave.current ??= crypto.randomUUID();
      return extrair(
        api.POST("/api/pedidos", {
          body: { chave: chave.current, itens: carrinho.itens(), endereco },
        }),
      );
    },
    onSuccess: () => carrinho.esvaziar(),
    onSettled: atualizar,
  });
}

export function useCancelarPedido(id: number) {
  const atualizar = useAtualizarTudo();
  return useMutation({
    mutationFn: () =>
      extrair(
        api.POST("/api/pedidos/{pedido_id}/cancelamento", { params: { path: { pedido_id: id } } }),
      ),
    onSettled: atualizar,
  });
}

/** Segundos que faltam para a reserva acabar, contados a partir da resposta da API. */
export function useTempoRestante(segundos: number, recebidoEm: number): number {
  const [agora, definirAgora] = useState(() => Date.now());
  useEffect(() => {
    if (segundos === 0) return;
    const relogio = setInterval(() => definirAgora(Date.now()), 1_000);
    return () => clearInterval(relogio);
  }, [segundos]);
  return Math.max(0, segundos - Math.max(0, Math.floor((agora - recebidoEm) / 1_000)));
}

export function formatarTempo(segundos: number): string {
  return `${Math.floor(segundos / 60)}:${String(segundos % 60).padStart(2, "0")}`;
}
