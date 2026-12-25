import react from "@vitejs/plugin-react";
import { defineConfig, type Plugin } from "vite";

/**
 * O navegador não desenha nada enquanto espera um estilo que está no <head>. Depois da abertura,
 * ele segura só o que vem em seguida, e a logo aparece na hora.
 */
const estiloDepoisDaAbertura: Plugin = {
  name: "estilo-depois-da-abertura",
  apply: "build",
  transformIndexHtml: {
    order: "post",
    handler(html) {
      const estilo = /\s*<link rel="stylesheet"[^>]*>/.exec(html)?.[0];
      const raiz = '<div id="raiz">';
      if (!estilo || !html.includes(raiz)) throw new Error("O index.html mudou de formato.");
      return html.replace(estilo, "").replace(raiz, `${estilo.trim()}\n    ${raiz}`);
    },
  },
};

export default defineConfig({
  plugins: [react(), estiloDepoisDaAbertura],
  server: {
    // Sem trocar o endereço de origem, que a API confere em toda alteração.
    proxy: { "/api": { target: "http://127.0.0.1:8080", changeOrigin: false } },
  },
});
