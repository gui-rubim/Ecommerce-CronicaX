import { randomUUID } from "node:crypto";

import { expect, test } from "@playwright/test";

import { criarAdministrador, preencherCadastro } from "./apoio";

test("administrador cadastra, abastece e desativa um produto", async ({ page }) => {
  const { email, senha } = criarAdministrador();
  const codigo = `T-${randomUUID().slice(0, 8)}`.toUpperCase();
  await page.goto("/entrar?voltar=/painel");
  await page.getByLabel("E-mail").fill(email);
  await page.getByLabel("Senha").fill(senha);
  await page.getByRole("button", { name: "Entrar", exact: true }).click();
  await expect(page.getByRole("heading", { name: "Resumo" })).toBeVisible();

  await page.getByRole("link", { name: "Produtos e estoque" }).click();
  await page.getByRole("link", { name: "Cadastrar produto" }).click();
  await expect(page.getByRole("heading", { name: "Cadastrar produto" })).toBeVisible();
  await page.getByLabel("Nome", { exact: true }).fill(`Produto ${codigo}`);
  await page.getByLabel("Código").fill(codigo);
  await page.getByLabel("Categoria").selectOption({ label: "Acessórios" });
  await page.getByLabel("Preço em reais").fill("1.234,56");
  await page.getByRole("button", { name: "Cadastrar" }).click();

  await expect(page.getByRole("heading", { name: "Estoque: 0" })).toBeVisible();
  await page.getByLabel("Unidades").fill("7");
  await page.getByLabel("Motivo").fill("Compra do fornecedor");
  await page.getByRole("button", { name: "Registrar" }).click();
  await expect(page.getByRole("heading", { name: "Estoque: 7" })).toBeVisible();
  await expect(page.getByRole("cell", { name: "+7" })).toBeVisible();

  await page.goto(`/produtos?busca=${codigo}`);
  await page.getByRole("link", { name: `Produto ${codigo}` }).click();
  await expect(page.getByText("R$ 1.234,56")).toBeVisible();
  await expect(page.getByText("Só 7 em estoque")).toBeVisible();

  // Desativa no fim, para o teste não deixar produto à venda.
  await page.goto("/painel/produtos");
  await page.getByLabel("Buscar por nome ou código").fill(codigo);
  await page.getByRole("link", { name: `Produto ${codigo}` }).click();
  await page.getByLabel("À venda").uncheck();
  await page.getByRole("button", { name: "Salvar" }).click();
  await expect(page.getByText("Alterações salvas.")).toBeVisible();
});

test("cliente comum não vê o painel", async ({ page }) => {
  await page.goto("/criar-conta");
  await preencherCadastro(page);
  await expect(page.getByRole("link", { name: "Painel" })).toHaveCount(0);
  await page.goto("/painel/pedidos");
  await expect(page.getByRole("heading", { name: "Página não encontrada" })).toBeVisible();
});
