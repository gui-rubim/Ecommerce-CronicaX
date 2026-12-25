import AxeBuilder from "@axe-core/playwright";
import { expect, test, type Page } from "@playwright/test";

async function conferir(page: Page, caminho: string, titulo: string | RegExp) {
  await page.goto(caminho);
  await expect(page.getByRole("heading", { level: 1, name: titulo })).toBeVisible();
  await expect(page.getByText("Carregando...")).toHaveCount(0);
  const { violations } = await new AxeBuilder({ page })
    .withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"])
    .analyze();
  expect(violations.map(({ id, nodes }) => [id, nodes[0]?.html]), caminho).toEqual([]);
  const sobra = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );
  expect(sobra, `${caminho} não pode rolar para o lado`).toBeLessThanOrEqual(0);
}

test("telas da loja", async ({ page }) => {
  await conferir(page, "/", "Monte o escritório");
  await conferir(page, "/produtos", "Produtos");
  await conferir(page, "/produtos/dock-usb-c-11-em-1", /Dock/);
  await page.getByRole("button", { name: "Adicionar ao carrinho" }).click();
  await conferir(page, "/carrinho", "Carrinho");
  await conferir(page, "/entrar", "Entrar");
  await conferir(page, "/criar-conta", "Criar conta");
});

test("checkout e pedido", async ({ page }) => {
  await page.goto("/produtos/dock-usb-c-11-em-1");
  await page.getByRole("button", { name: "Adicionar ao carrinho" }).click();
  await page.goto("/entrar?voltar=/checkout");
  await page.getByRole("button", { name: "Entrar como cliente" }).click();
  await expect(page).toHaveURL("/checkout");
  await conferir(page, "/checkout", "Finalizar pedido");
  await page.getByRole("button", { name: "Preencher com endereço fictício" }).click();
  await page.getByRole("button", { name: "Reservar e ir para o pagamento" }).click();
  await page.getByRole("button", { name: /^Pagar/ }).click();
  await expect(page.getByRole("heading", { name: "Banco simulado" })).toBeVisible();
  await conferir(page, new URL(page.url()).pathname, /^Pedido \d+$/);
  await conferir(page, "/pedidos", "Meus pedidos");
});

test("painel", async ({ page }) => {
  await page.goto("/entrar");
  await page.getByRole("button", { name: "Entrar como administrador" }).click();
  await expect(page).toHaveURL(/\/painel$/);
  await conferir(page, "/painel", "Resumo");
  await conferir(page, "/painel/produtos", /Produtos/);
  await conferir(page, "/painel/produtos/novo", "Cadastrar produto");
  await conferir(page, "/painel/produtos/1", /./);
  await conferir(page, "/painel/pedidos", "Pedidos");
});
