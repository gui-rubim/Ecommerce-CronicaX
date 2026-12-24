import { defineConfig, devices } from "@playwright/test";

// Roda contra o ambiente do Docker Compose, com o banco de demonstração.
export default defineConfig({
  testDir: "e2e",
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  reporter: "list",
  timeout: 20_000,
  use: {
    baseURL: process.env.SITE_URL ?? "http://localhost:8080",
    locale: "pt-BR",
    screenshot: "only-on-failure",
  },
  projects: [
    { name: "computador", use: devices["Desktop Chrome"] },
    { name: "celular", use: devices["Pixel 7"] },
  ],
});
