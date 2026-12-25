import { useQuery, useQueryClient } from "@tanstack/react-query";
import { useSearchParams } from "react-router";

import { api, extrair, type Esquemas } from "./api/cliente";

export type Produto = Esquemas["ProdutoSaida"];
type Pagina = Esquemas["PaginaDeProdutos"];
export type Ordem = Esquemas["Ordem"];

export const ORDENS: Record<Ordem, string> = {
  novidades: "Novidades",
  menor_preco: "Menor preço",
  maior_preco: "Maior preço",
  nome: "Nome",
};

export type Filtros = {
  busca?: string;
  categoria?: string;
  ordem?: Ordem;
  pagina?: number;
  por_pagina?: number;
};

const POR_PAGINA = 12;

/** O pedido da tela inicial. Com até 48 produtos, traz a loja inteira de uma vez. */
export const VITRINE: Filtros = { por_pagina: 48 };

export function useCategorias() {
  return useQuery({
    queryKey: ["categorias"],
    queryFn: () => extrair(api.GET("/api/categorias")),
    staleTime: 5 * 60_000,
  });
}

/** Monta uma página do catálogo a partir da vitrine, se ela tiver tudo o que é preciso. */
export function recortar(vitrine: Pagina | undefined, filtros: Filtros): Pagina | undefined {
  const { busca, categoria, ordem = "novidades", pagina = 1, por_pagina = POR_PAGINA } = filtros;
  if (!vitrine || vitrine.paginas > 1 || busca || ordem !== "novidades") return undefined;

  const todos = vitrine.itens.filter((item) => !categoria || item.categoria.slug === categoria);
  return {
    itens: todos.slice((pagina - 1) * por_pagina, pagina * por_pagina),
    total: todos.length,
    pagina,
    paginas: Math.ceil(todos.length / por_pagina),
  };
}

export function useProdutos(filtros: Filtros) {
  const guardado = useQueryClient();
  return useQuery({
    queryKey: ["produtos", filtros],
    queryFn: () => extrair(api.GET("/api/produtos", { params: { query: filtros } })),
    // Mostra na hora o que já dá para saber e troca pela resposta da API quando ela chega.
    placeholderData: (anterior: Pagina | undefined) =>
      recortar(guardado.getQueryData<Pagina>(["produtos", VITRINE]), filtros) ?? anterior,
  });
}

export function useProduto(slug: string) {
  const guardado = useQueryClient();
  return useQuery({
    queryKey: ["produto", slug],
    queryFn: () => extrair(api.GET("/api/produtos/{slug}", { params: { path: { slug } } })),
    // Quem veio de uma lista já tem o produto: a tela abre sem esperar.
    placeholderData: () =>
      guardado
        .getQueriesData<Pagina>({ queryKey: ["produtos"] })
        .flatMap(([, lista]) => lista?.itens ?? [])
        .find((produto) => produto.slug === slug),
    // Mantém o estoque da página perto do real.
    refetchInterval: 15_000,
  });
}

/** Filtros do catálogo guardados no endereço, para dar para compartilhar e voltar. */
export function useFiltrosDoCatalogo() {
  const [parametros, definirParametros] = useSearchParams();
  const ordem = parametros.get("ordem");
  const pagina = Number(parametros.get("pagina"));

  const filtros: Filtros = {
    busca: parametros.get("busca") || undefined,
    categoria: parametros.get("categoria") || undefined,
    ordem: ordem && ordem in ORDENS ? (ordem as Ordem) : "novidades",
    pagina: Number.isInteger(pagina) && pagina > 0 ? pagina : 1,
  };

  function mudar(novos: Filtros) {
    // Mudar qualquer filtro volta para a primeira página.
    const juntos = { ...filtros, pagina: 1, ...novos };
    const limpos = Object.entries(juntos).filter(
      ([nome, valor]) => valor && !(nome === "pagina" && valor === 1) && valor !== "novidades",
    );
    definirParametros(
      limpos.map(([nome, valor]): [string, string] => [nome, String(valor)]),
      // Só a troca de página volta para o topo. Os filtros ficam onde a pessoa está mexendo.
      { preventScrollReset: !novos.pagina },
    );
  }

  return { filtros, mudar };
}

/** Os que têm menos unidades, sem contar os esgotados. */
export function quaseAcabando(produtos: Produto[], limite = 15): Produto[] {
  return produtos
    .filter(({ quantidade }) => quantidade > 0 && quantidade <= limite)
    .sort((a, b) => a.quantidade - b.quantidade)
    .slice(0, 3);
}

export function descreverEstoque(quantidade: number): string {
  if (quantidade === 0) return "Esgotado";
  if (quantidade === 1) return "Última unidade";
  if (quantidade <= 10) return `Só ${quantidade} em estoque`;
  return "Em estoque";
}
