import { expect, test, type Page } from "@playwright/test";

const situacao = (page: Page, texto: string) => page.getByText(texto, { exact: true });

/** Do clique em "Entrar como cliente" até o pedido reservado, sem digitar nada. */
async function reservar(page: Page, slug: string) {
  await page.goto("/");
  await page.getByRole("button", { name: "Entrar como cliente" }).click();
  await expect(page.getByText("Olá, Visitante")).toBeVisible();
  await expect(page).toHaveURL(/\/produtos$/);
  await page.goto(`/produtos/${slug}`);
  await page.getByRole("button", { name: "Adicionar ao carrinho" }).click();
  await page.getByRole("link", { name: "Finalizar pedido" }).click();
  await page.getByRole("button", { name: "Preencher com endereço fictício" }).click();
  await page.getByRole("button", { name: "Reservar e ir para o pagamento" }).click();
  await expect(situacao(page, "Aguardando pagamento")).toBeVisible();
}

test("compra completa: recusa, nova tentativa, aprovação e envio pelo painel", async ({ page }) => {
  await reservar(page, "caixa-de-som-jbl-portatil");
  await page.getByRole("button", { name: "Pagar R$ 348,00" }).click();
  await page.getByRole("button", { name: "Recusar" }).click();
  await expect(page.getByText(/O estoque continua reservado/)).toBeVisible();

  await page.getByRole("button", { name: /^Pagar/ }).click();
  await page.getByRole("button", { name: "Aprovar" }).click();
  await expect(situacao(page, "Pago")).toBeVisible();
  await expect(page.getByRole("button", { name: /Pagar|Aprovar|Cancelar/ })).toHaveCount(0);

  const pedido = `Pedido ${page.url().split("/").pop()}:`;
  await page.getByRole("button", { name: "Sair" }).click();
  await page.getByRole("link", { name: "Entrar", exact: true }).click();
  await page.getByRole("button", { name: "Entrar como administrador" }).click();
  await expect(page.getByRole("heading", { name: "Resumo" })).toBeVisible();
  await page.getByLabel("Painel").getByRole("link", { name: "Pedidos" }).click();
  const linha = page.getByRole("listitem").filter({ hasText: pedido });
  await linha.getByText(pedido).click();
  await expect(linha.getByText("Nome e endereço ficam ocultos na demonstração.")).toBeVisible();
  await linha.getByRole("button", { name: "Marcar como enviado" }).click();
  await expect(linha.getByText(/: Enviado,/)).toBeVisible();
});

test("pagamento aprovado depois de a reserva vencer", async ({ page }) => {
  await reservar(page, "headset-com-cancelamento-de-ruido");
  await page.getByRole("button", { name: /^Pagar/ }).click();
  await page.getByRole("button", { name: "Deixar a reserva vencer" }).click();
  await expect(situacao(page, "Reserva expirada")).toBeVisible();

  await page.getByRole("button", { name: "Aprovar com atraso" }).click();

  await expect(situacao(page, "Pago")).toBeVisible();
});
