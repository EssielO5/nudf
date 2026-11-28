import { describe, expect, it } from "vitest";
import { pwaRuntimeCaching } from "../../pwa-runtime-caching.mjs";

/**
 * Contrat PWA (#41, #59, #75) : le service worker ne doit jamais mettre en
 * cache l'écran restaurateur, l'espace admin ni leurs payloads RSC (le lien
 * magique est un secret porteur, le back-office contient des PII). La règle
 * vit dans `pwa-runtime-caching.mjs` pour être testable, et `next.config.mjs`
 * la consomme telle quelle.
 */
describe("PWA : lien magique hors cache", () => {
  const networkOnly = pwaRuntimeCaching.find(
    (entry) => entry.handler === "NetworkOnly",
  );

  it("déclare une règle NetworkOnly pour les liens magiques", () => {
    expect(networkOnly).toBeDefined();
  });

  it("couvre les URLs signées en français et en anglais", () => {
    const pattern = networkOnly?.urlPattern;
    if (!(pattern instanceof RegExp)) {
      throw new Error("urlPattern doit être une RegExp");
    }

    expect(
      pattern.test("https://nudf.test/fr/r/le-palais?signature=abc"),
    ).toBe(true);
    expect(
      pattern.test("https://nudf.test/en/r/le-palais?signature=abc"),
    ).toBe(true);
  });

  it("ne capture pas la fiche publique ni la liste", () => {
    const pattern = networkOnly?.urlPattern;
    if (!(pattern instanceof RegExp)) {
      throw new Error("urlPattern doit être une RegExp");
    }

    expect(pattern.test("https://nudf.test/fr/restaurants/le-palais")).toBe(
      false,
    );
    expect(pattern.test("https://nudf.test/fr/restaurants")).toBe(false);
  });

  it("déclare une règle NetworkOnly pour les écrans de session (#59)", () => {
    const patterns = pwaRuntimeCaching
      .filter((entry) => entry.handler === "NetworkOnly")
      .map((entry) => entry.urlPattern)
      .filter((pattern) => pattern instanceof RegExp);

    const authPattern = patterns.find(
      (pattern) =>
        pattern.test("https://nudf.test/fr/auth/login") &&
        pattern.test("https://nudf.test/en/auth/register"),
    );

    expect(authPattern).toBeDefined();
    expect(authPattern?.test("https://nudf.test/fr/restaurateur")).toBe(true);
    expect(authPattern?.test("https://nudf.test/fr/admin/commandes")).toBe(true);
    expect(
      authPattern?.test("https://nudf.test/fr/admin/commandes/42"),
    ).toBe(true);
    expect(authPattern?.test("https://nudf.test/en/admin/commandes/42")).toBe(
      true,
    );
    expect(authPattern?.test("https://nudf.test/fr/restaurants")).toBe(false);
  });
});
