import { expect, test } from "@playwright/test";

import { preencherCadastro } from "./apoio";

test("do carrinho vazio de conta até o pedido reservado e cancelado", async ({ page }) => {
  await page.route("https://viacep.com.br/**", (rota) =>
    rota.fulfill({
      json: { logradouro: "Praça da Sé", bairro: "Sé", localidade: "São Paulo", uf: "SP" },
    }),
  );
  await page.goto("/produtos/kit-teclado-e-mouse-sem-fio");
  await page.getByRole("button", { name: "Adicionar ao carrinho" }).click();
  await page.getByRole("link", { name: "Finalizar pedido" }).click();

  // Sem conta, passa pelo cadastro e volta para o checkout.
  await expect(page).toHaveURL(/\/entrar\?voltar=/);
  await page.getByRole("link", { name: "Criar conta" }).click();
  await preencherCadastro(page);
  await expect(page).toHaveURL(/\/checkout$/);

  await page.getByLabel("Destinatário").fill("Cliente de Teste");
  await page.getByLabel("CEP").fill("01001-000");
  await page.getByLabel("CEP").blur();
  await expect(page.getByLabel("Cidade")).toHaveValue("São Paulo");
  await page.getByLabel("Número").fill("100");
  await page.getByRole("button", { name: "Reservar e ir para o pagamento" }).click();

  await expect(page).toHaveURL(/\/pedidos\/\d+$/);
  await expect(page.getByText("Aguardando pagamento")).toBeVisible();
  await expect(page.getByRole("timer")).toHaveText(/^(30:00|29:\d\d)$/);
  await expect(page.getByText("R$ 378,00", { exact: true })).toBeVisible();
  await expect(page.getByRole("link", { name: "Carrinho (0)" })).toBeVisible();

  await page.getByRole("button", { name: "Cancelar pedido" }).click();
  await expect(page.getByText("Cancelado", { exact: true })).toBeVisible();
  await page.getByRole("link", { name: "Todos os meus pedidos" }).click();
  await expect(page.getByRole("listitem").filter({ hasText: "Cancelado" })).toHaveCount(1);
});
