import { expect, test } from "@playwright/test";

test("avisa quando a API está acordando e se recupera sozinha", async ({ page }) => {
  let dormindo = true;
  await page.route("**/api/**", (rota) =>
    dormindo ? rota.fulfill({ status: 502, body: "" }) : rota.continue(),
  );
  await page.goto("/produtos");
  const aviso = page.getByText(/está acordando/);
  await expect(aviso).toBeVisible();
  await expect(page.getByRole("alert")).toBeVisible();

  dormindo = false;

  await expect(aviso).toHaveCount(0);
  await expect(page.getByRole("link", { name: "Dock USB-C 11 em 1" })).toBeVisible();
});
