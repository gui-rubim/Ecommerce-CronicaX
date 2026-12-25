import { keepPreviousData, useQuery } from "@tanstack/react-query";
import { useSyncExternalStore } from "react";

import { api, extrair, type Esquemas } from "./api/cliente";

export type Item = Esquemas["ItemEntrada"];

export const QUANTIDADE_MAXIMA = 999;
const CHAVE = "cronicax:carrinho";
const VAZIO: Item[] = [];

function ler(): Item[] {
  try {
    const guardado: unknown = JSON.parse(localStorage.getItem(CHAVE) ?? "[]");
    if (!Array.isArray(guardado)) return VAZIO;
    return guardado.filter(
      (item): item is Item =>
        Number.isInteger(item?.produto_id) &&
        Number.isInteger(item?.quantidade) &&
        item.quantidade > 0 &&
        item.quantidade <= QUANTIDADE_MAXIMA,
    );
  } catch {
    return VAZIO;
  }
}

let itens = ler();
const ouvintes = new Set<() => void>();

function guardar(novos: Item[]) {
  itens = novos;
  try {
    localStorage.setItem(CHAVE, JSON.stringify(novos));
  } catch {
    // Navegador sem armazenamento: o carrinho vale só até recarregar.
  }
  ouvintes.forEach((avisar) => avisar());
}

// Outra aba mudou o carrinho.
window.addEventListener("storage", (evento) => {
  if (evento.key !== CHAVE && evento.key !== null) return;
  itens = ler();
  ouvintes.forEach((avisar) => avisar());
});

function assinar(ouvinte: () => void) {
  ouvintes.add(ouvinte);
  return () => ouvintes.delete(ouvinte);
}

export const carrinho = {
  itens: () => itens,

  /** Quantidade zero tira o produto do carrinho. */
  definir(produto_id: number, quantidade: number) {
    const limitada = Math.min(Math.max(Math.trunc(quantidade) || 0, 0), QUANTIDADE_MAXIMA);
    if (limitada === 0) return guardar(itens.filter((item) => item.produto_id !== produto_id));
    const existe = itens.some((item) => item.produto_id === produto_id);
    guardar(
      existe
        ? itens.map((item) =>
            item.produto_id === produto_id ? { produto_id, quantidade: limitada } : item,
          )
        : [...itens, { produto_id, quantidade: limitada }],
    );
  },

  adicionar(produto_id: number, quantidade = 1) {
    const atual = itens.find((item) => item.produto_id === produto_id)?.quantidade ?? 0;
    carrinho.definir(produto_id, atual + quantidade);
  },

  esvaziar: () => guardar(VAZIO),
};

export function useItensDoCarrinho(): Item[] {
  return useSyncExternalStore(assinar, carrinho.itens);
}

/** Preço, frete e estoque sempre vêm da API. O navegador só guarda as quantidades. */
export function useCarrinhoCalculado() {
  const atuais = useItensDoCarrinho();
  return useQuery({
    queryKey: ["carrinho", atuais],
    queryFn: () => extrair(api.POST("/api/carrinho", { body: { itens: atuais } })),
    enabled: atuais.length > 0,
    placeholderData: keepPreviousData,
    staleTime: 0,
  });
}
