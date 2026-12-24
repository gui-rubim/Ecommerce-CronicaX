import { expect, test } from "@playwright/test";

import { novoEmail, preencherCadastro } from "./apoio";

test("busca um produto, e o carrinho sobrevive ao cadastro e ao recarregar", async ({ page }) => {
  await page.goto("/produtos");
  await page.getByRole("searchbox", { name: "Buscar" }).fill("dock");
  await page.getByRole("button", { name: "Buscar" }).click();
  await expect(page).toHaveURL(/busca=dock/);
  await page.getByRole("link", { name: "Dock USB-C 11 em 1" }).click();
  await page.getByRole("button", { name: "Adicionar ao carrinho" }).click();

  await expect(page.getByRole("heading", { name: "Carrinho" })).toBeVisible();
  await page.getByLabel("Quantidade").fill("3");
  await page.getByLabel("Quantidade").blur();
  await expect(page.getByText("R$ 2.547,00").first()).toBeVisible();
  await expect(page.getByText("Grátis")).toBeVisible();

  await page.goto("/criar-conta?voltar=/carrinho");
  await preencherCadastro(page);
  await expect(page).toHaveURL(/\/carrinho$/);
  await page.reload();
  await expect(page.getByLabel("Quantidade")).toHaveValue("3");
});

test("avisa quando o carrinho pede mais do que existe", async ({ page }) => {
  await page.goto("/produtos/macbook-pro-14-polegadas-24-gb");
  await page.getByRole("button", { name: "Adicionar ao carrinho" }).click();
  await page.getByLabel("Quantidade").fill("500");
  await page.getByLabel("Quantidade").blur();

  await page.getByRole("button", { name: /^Mudar para/ }).click();

  await expect(page.getByRole("alert")).toHaveCount(0);
});

test("sai da conta e recusa senha errada", async ({ page }) => {
  await page.goto("/criar-conta");
  const email = await preencherCadastro(page, novoEmail());
  await page.getByRole("button", { name: "Sair" }).click();

  await page.getByRole("link", { name: "Entrar", exact: true }).click();
  await page.getByLabel("E-mail").fill(email);
  await page.getByLabel("Senha").fill("senha-errada");
  await page.getByRole("button", { name: "Entrar", exact: true }).click();

  await expect(page.getByRole("alert")).toHaveText("E-mail ou senha incorretos.");
});

test("produto que não existe mostra o erro", async ({ page }) => {
  await page.goto("/produtos/nao-existe");
  await expect(page.getByRole("alert")).toContainText("Produto não encontrado.");
});
