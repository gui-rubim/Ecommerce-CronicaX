import reactHooks from "eslint-plugin-react-hooks";
import { defineConfig, globalIgnores } from "eslint/config";
import tseslint from "typescript-eslint";

export default defineConfig([
  globalIgnores(["dist", "src/logica/api/esquema.d.ts"]),
  tseslint.configs.recommended,
  reactHooks.configs.flat.recommended,
  {
    // A lógica não conhece as telas. É isso que permite trocar o visual inteiro.
    files: ["src/logica/**"],
    rules: { "no-restricted-imports": ["error", { patterns: ["**/telas/**", "*.css"] }] },
  },
]);
