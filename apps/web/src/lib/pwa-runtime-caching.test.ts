import { describe, expect, it } from "vitest";
import { pwaRuntimeCaching } from "../../pwa-runtime-caching.mjs";

/**
 * Contrat PWA (#41, #59, #74, #75) : le service worker ne doit jamais mettre
 * en cache un lien magique, une réponse d'API ni un écran de session, de
 * compte, de commande ou de back-office. Les règles vivent dans
 * `pwa-runtime-caching.mjs` pour être testables et `next.config.mjs` les
 * consomme telles quelles.
 */
function networkOnlyPatterns(): RegExp[] {
  return pwaRuntimeCaching
    .filter((entry) => entry.handler === "NetworkOnly")
    .map((entry) => entry.urlPattern)
    .filter((pattern): pattern is RegExp => pattern instanceof RegExp);
}

function patternMatching(urls: string[]): RegExp | undefined {
  return networkOnlyPatterns().find((pattern) =>
    urls.every((url) => pattern.test(url)),
  );
}

describe("PWA : données privées hors cache", () => {
  it("déclare une règle NetworkOnly pour les liens magiques", () => {
    const pattern = patternMatching([
      "https://nudf.test/fr/r/le-palais?signature=abc",
      "https://nudf.test/en/r/le-palais?signature=abc",
    ]);

    expect(pattern).toBeDefined();
    expect(pattern?.test("https://nudf.test/fr/restaurants/le-palais")).toBe(
      false,
    );
    expect(pattern?.test("https://nudf.test/fr/restaurants")).toBe(false);
  });

  it("déclare une règle NetworkOnly pour toutes les réponses d'API", () => {
    const pattern = patternMatching([
      "http://localhost:8000/api/v1/client/orders",
      "https://api.nudf.test/api/v1/client/profile",
      "https://api.nudf.test/api/v1/auth/me",
      "https://api.nudf.test/api/v1/restaurant/orders",
      "https://api.nudf.test/api/v1/admin/orders",
    ]);

    expect(pattern).toBeDefined();
    expect(pattern?.test("https://nudf.test/fr/restaurants")).toBe(false);
    expect(pattern?.test("https://nudf.test/fr/compte")).toBe(false);
  });

  it("déclare une règle NetworkOnly pour les écrans de session et de compte", () => {
    const pattern = patternMatching([
      "https://nudf.test/fr/auth/login",
      "https://nudf.test/en/auth/register",
      "https://nudf.test/fr/restaurateur",
      "https://nudf.test/fr/restaurateur/commandes",
      "https://nudf.test/fr/compte",
      "https://nudf.test/fr/compte/commandes/NUD-20261127-ABCDEFGHIJ",
      "https://nudf.test/fr/panier/commande",
      "https://nudf.test/fr/commandes/NUD-20261127-ABCDEFGHIJ",
      "https://nudf.test/fr/paiement/retour",
      "https://nudf.test/fr/admin/order",
      "https://nudf.test/fr/admin/commandes/42",
      "https://nudf.test/fr/admin/erreurs/42",
    ]);

    expect(pattern).toBeDefined();
    expect(pattern?.test("https://nudf.test/fr/restaurants")).toBe(false);
    expect(pattern?.test("https://nudf.test/fr/panier")).toBe(false);
  });
});
