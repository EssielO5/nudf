import { defineConfig } from "@playwright/test";
import { WEB_URL } from "./e2e/config";

/**
 * E2E lot 1-Tests (Playwright 1.63.0 via npx - pas de dépendance workspace,
 * Device Guard bloque pnpm ; version à épingler en devDependency quand pnpm
 * refonctionne : `pnpm add -D @playwright/test@1.63.0 --filter web`).
 * Navigateur : Edge installé (canal msedge, signé Microsoft).
 * Lancement : API + web allumés, puis
 *   npx -y @playwright/test@1.63.0 test
 * (depuis apps/web).
 */
export default defineConfig({
  testDir: "./e2e",
  timeout: 60000,
  use: {
    baseURL: WEB_URL,
    channel: "msedge",
    locale: "fr-FR",
    geolocation: { longitude: 2.4357, latitude: 6.3654 },
    permissions: ["geolocation", "clipboard-write"],
  },
});
