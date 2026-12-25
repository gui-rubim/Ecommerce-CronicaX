import { execFileSync } from "node:child_process";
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

/** Usa o mesmo comando que o dono da loja usa para criar o administrador. */
export function criarAdministrador() {
  const email = novoEmail();
  const senha = randomUUID();
  execFileSync(
    "docker",
    ["compose", "exec", "-T", "loja", "php", "sistema/artisan", "loja:criar-admin"],
    { input: `Dona da Loja\n${email}\n${senha}\n`, stdio: ["pipe", "ignore", "ignore"] },
  );
  return { email, senha };
}
