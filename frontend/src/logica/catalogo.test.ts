// @vitest-environment jsdom
import { describe, expect, test } from "vitest";

import { descreverEstoque, quaseAcabando, recortar, type Produto } from "./catalogo";

test.each([
  [0, "Esgotado"],
  [1, "Última unidade"],
  [10, "Só 10 em estoque"],
  [11, "Em estoque"],
])("estoque %i aparece como %s", (quantidade, texto) => {
  expect(descreverEstoque(quantidade)).toBe(texto);
});

test("quase acabando traz os 3 com menos unidades e ignora os esgotados", () => {
  const produtos = [40, 6, 0, 15, 1, 12].map((quantidade) => ({ quantidade }) as Produto);

  expect(quaseAcabando(produtos).map(({ quantidade }) => quantidade)).toEqual([1, 6, 12]);
});

describe("recorte da vitrine", () => {
  const itens = ["audio", "monitores", "audio"].map(
    (slug, id) => ({ id, categoria: { slug } }) as Produto,
  );
  const vitrine = { itens, total: 3, pagina: 1, paginas: 1 };

  test("filtra a categoria e refaz a contagem", () => {
    expect(recortar(vitrine, { categoria: "audio" })).toEqual({
      itens: [itens[0], itens[2]],
      total: 2,
      pagina: 1,
      paginas: 1,
    });
  });

  test("respeita a página pedida", () => {
    expect(recortar(vitrine, { pagina: 2, por_pagina: 2 })).toEqual({
      itens: [itens[2]],
      total: 3,
      pagina: 2,
      paginas: 2,
    });
  });

  test.each([{ busca: "dock" }, { ordem: "menor_preco" as const }])(
    "deixa para a API o que só ela sabe responder: %o",
    (filtros) => {
      expect(recortar(vitrine, filtros)).toBeUndefined();
    },
  );

  test("não adivinha quando a vitrine está incompleta", () => {
    expect(recortar({ ...vitrine, paginas: 2 }, {})).toBeUndefined();
    expect(recortar(undefined, {})).toBeUndefined();
  });
});
