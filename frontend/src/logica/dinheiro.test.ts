import { expect, test } from "vitest";

import { formatarPreco } from "./dinheiro";

test("formata centavos em reais", () => {
  // O Intl separa o símbolo com um espaço que não quebra linha.
  expect(formatarPreco(1899900)).toBe("R$\u00a018.999,00");
  expect(formatarPreco(5)).toBe("R$\u00a00,05");
});
