import { describe, expect, it } from "vitest";
import { pwaRuntimeCaching } from "../../pwa-runtime-caching.mjs";

/**
 * Contrat PWA (#41) : le service worker ne doit jamais mettre en cache
 * l'écran restaurateur ni son payload RSC (le lien magique est un secret
 * porteur). La règle vit dans `pwa-runtime-caching.mjs` pour être testable,
 * et `next.config.mjs` la consomme telle quelle.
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
});
