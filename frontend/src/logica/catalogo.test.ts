// @vitest-environment jsdom
import { expect, test } from "vitest";

import { descreverEstoque, quaseAcabando, type Produto } from "./catalogo";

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
