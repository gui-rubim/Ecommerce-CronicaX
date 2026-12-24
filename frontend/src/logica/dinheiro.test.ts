import { expect, test } from "vitest";

import { formatarPreco, lerPreco } from "./dinheiro";

test("formata centavos em reais", () => {
  // O Intl separa o símbolo com um espaço que não quebra linha.
  expect(formatarPreco(1899900)).toBe("R$\u00a018.999,00");
  expect(formatarPreco(5)).toBe("R$\u00a00,05");
});

test.each([
  ["1.234,56", 123456],
  ["1234,5", 123450],
  ["R$ 19", 1900],
  ["19,99", 1999],
  ["19.99", null],
  ["-5", null],
  ["", null],
  ["1,234", null],
])("lê o preço %s como %s", (texto, centavos) => {
  expect(lerPreco(texto)).toBe(centavos);
});
