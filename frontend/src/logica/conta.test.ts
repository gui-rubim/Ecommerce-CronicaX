// @vitest-environment jsdom
import { expect, test } from "vitest";

import { destinoSeguro } from "./conta";

test.each([
  ["/carrinho", "/carrinho"],
  ["/pedidos/3?x=1", "/pedidos/3?x=1"],
  [null, "/"],
  ["https://malicioso.example", "/"],
  ["//malicioso.example", "/"],
  ["/\\malicioso.example", "/"],
])("voltar=%s leva para %s", (voltar, destino) => {
  expect(destinoSeguro(voltar)).toBe(destino);
});
