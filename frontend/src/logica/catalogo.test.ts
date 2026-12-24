// @vitest-environment jsdom
import { expect, test } from "vitest";

import { descreverEstoque } from "./catalogo";

test.each([
  [0, "Esgotado"],
  [1, "Última unidade"],
  [10, "Só 10 em estoque"],
  [11, "Em estoque"],
])("estoque %i aparece como %s", (quantidade, texto) => {
  expect(descreverEstoque(quantidade)).toBe(texto);
});
