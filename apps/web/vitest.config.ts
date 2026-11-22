import { fileURLToPath } from "node:url";
import { defineConfig } from "vitest/config";

/**
 * Tests unitaires du web (lot #29) : logique pure des modules `src/lib`,
 * sans DOM ni serveur. L'alias reprend celui du tsconfig (`@/*` -> `src/*`).
 */
export default defineConfig({
  // Les composants serveur sont compilés par Next en runtime JSX automatique ;
  // Vitest doit suivre la même transformation pour les rendre en test (#50).
  esbuild: {
    jsx: "automatic",
  },
  resolve: {
    alias: {
      "@": fileURLToPath(new URL("./src", import.meta.url)),
    },
  },
  test: {
    environment: "node",
    include: ["src/**/*.test.ts"],
  },
});
