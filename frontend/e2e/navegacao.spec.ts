import { expect, test } from "@playwright/test";

test("produto abre na hora e no topo, e voltar mantém o lugar na lista", async ({ page }) => {
  await page.goto("/produtos");
  const ultimo = page.locator(".vitrine li").last().getByRole("link");
  await ultimo.scrollIntoViewIfNeeded();
  const altura = await page.evaluate(() => window.scrollY);
  expect(altura).toBeGreaterThan(0);

  // A API nunca responde: o que aparece veio da lista.
  await page.route("**/api/produtos/*", () => {});
  const nome = await ultimo.innerText();
  // O click() do Playwright rolaria a página antes de clicar.
  await ultimo.dispatchEvent("click");
  await expect(page.getByRole("heading", { level: 1, name: nome })).toBeVisible();
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);

  await page.goBack();
  await expect(ultimo).toBeVisible();
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(altura);
});

test("a abertura sai mesmo se as fontes não chegarem", async ({ page }) => {
  await page.route("**/*.woff2", () => {});
  await page.goto("/", { waitUntil: "commit" });
  await expect(page.locator("#abertura")).toBeVisible();
  await expect(page.locator("#abertura")).toBeHidden();
  await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
});

test("a logo da abertura aparece antes dos estilos e do código", async ({ page }) => {
  await page.route(/assets\/.*\.(css|js)$/, () => {});
  await page.goto("/", { waitUntil: "commit" });
  await expect
    .poll(() => page.evaluate(() => performance.getEntriesByName("first-contentful-paint").length))
    .toBe(1);
});

test("fontes são pedidas uma vez só e ficam guardadas", async ({ page }) => {
  const pedidas: string[] = [];
  page.on("response", async (resposta) => {
    if (!resposta.url().endsWith(".woff2")) return;
    pedidas.push(resposta.url());
    expect(resposta.headers()["cache-control"]).toContain("immutable");
  });
  await page.goto("/");
  await page.waitForLoadState("networkidle");
  expect(new Set(pedidas).size).toBe(2);
  expect(pedidas).toHaveLength(2);
});

test("rodapé leva ao GitHub do autor", async ({ page }) => {
  await page.goto("/");
  const rodape = page.getByRole("contentinfo");
  await expect(rodape).toContainText("Feito por Guilherme Rubim");
  await expect(rodape.getByRole("link", { name: "GitHub" })).toHaveAttribute(
    "href",
    "https://github.com/gui-rubim",
  );
});
