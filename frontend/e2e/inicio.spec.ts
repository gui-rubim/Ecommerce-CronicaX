import { expect, test } from "@playwright/test";

test("painel da abertura leva para a categoria", async ({ page }) => {
  await page.goto("/");
  await page.getByRole("link", { name: "Celulares" }).click();

  await expect(page).toHaveURL("/produtos?categoria=smartphones");
  await expect(page.getByRole("heading", { level: 1, name: "Smartphones" })).toBeVisible();
  await expect(page.getByRole("button", { name: "Smartphones" })).toHaveAttribute(
    "aria-pressed",
    "true",
  );
});

test("Buscar no topo abre o catálogo com o campo pronto", async ({ page }) => {
  await page.goto("/");
  await page.getByRole("link", { name: "Buscar" }).click();
  await expect(page.getByRole("searchbox")).toBeFocused();

  await page.keyboard.type("dock");
  await page.keyboard.press("Enter");

  await expect(page.getByRole("status").filter({ hasText: "1 produto" })).toBeVisible();
});
