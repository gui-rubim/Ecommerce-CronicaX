import { randomUUID } from "node:crypto";

import type { Page } from "@playwright/test";

export const novoEmail = () => `teste-${randomUUID()}@example.com`;

export async function preencherCadastro(page: Page, email = novoEmail()) {
  await page.getByLabel("Nome").fill("Cliente de Teste");
  await page.getByLabel("E-mail").fill(email);
  await page.getByLabel(/^Senha/).fill("senha-de-teste");
  await page.getByRole("button", { name: "Criar conta" }).click();
  await page.getByText("Olá, Cliente de Teste").waitFor();
  return email;
}
