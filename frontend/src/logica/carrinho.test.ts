// @vitest-environment jsdom
import { beforeEach, expect, test, vi } from "vitest";

beforeEach(() => {
  localStorage.clear();
  vi.resetModules();
});

const abrir = async () => (await import("./carrinho")).carrinho;

test("soma, define e remove", async () => {
  const carrinho = await abrir();
  carrinho.adicionar(1);
  carrinho.adicionar(1, 2);
  carrinho.adicionar(2);
  expect(carrinho.itens()).toEqual([
    { produto_id: 1, quantidade: 3 },
    { produto_id: 2, quantidade: 1 },
  ]);
  carrinho.definir(1, 0);
  expect(carrinho.itens()).toEqual([{ produto_id: 2, quantidade: 1 }]);
});

test("respeita o limite e ignora valor inválido", async () => {
  const carrinho = await abrir();
  carrinho.definir(1, 5000);
  expect(carrinho.itens()).toEqual([{ produto_id: 1, quantidade: 999 }]);
  carrinho.definir(1, Number.NaN);
  expect(carrinho.itens()).toEqual([]);
});

test("sobrevive ao recarregar a página", async () => {
  (await abrir()).adicionar(7, 2);
  vi.resetModules();
  expect((await abrir()).itens()).toEqual([{ produto_id: 7, quantidade: 2 }]);
});

test.each(["{quebrado", '{"a":1}', '[{"produto_id":"x","quantidade":1}, null]'])(
  "ignora conteúdo estragado: %s",
  async (conteudo) => {
    localStorage.setItem("cronicax:carrinho", conteudo);
    expect((await abrir()).itens()).toEqual([]);
  },
);
