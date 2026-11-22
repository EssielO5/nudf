import { describe, expect, it } from "vitest";
import { restaurantImage } from "@/lib/restaurant-images";

/**
 * Photos de démonstration (#49) : les 38 fiches ajoutées réutilisent les
 * fichiers existants par cuisine, sans nouvelle licence.
 */

describe("restaurantImage", () => {
  it("garde la photo dédiée d'une fiche historique", () => {
    expect(restaurantImage("pasta-paradise", "Italienne")).toBe(
      "/images/restaurants/pasta-paradise.jpg",
    );
  });

  it("réutilise une photo existante pour une nouvelle fiche", () => {
    const image = restaurantImage("il-forno-di-cotonou", "Italienne");

    expect(image).toBe("/images/restaurants/pasta-paradise.jpg");
    expect(image.startsWith("/images/restaurants/")).toBe(true);
  });

  it("retombe sur le visuel générique sans slug ni cuisine connus", () => {
    expect(restaurantImage("inconnu", "Cuisine inconnue")).toBe(
      "/images/maquis-hero.jpg",
    );
  });

  it("n'accepte jamais une source venue du contenu public", () => {
    const image = restaurantImage("../../etc/passwd", "javascript:alert(1)");

    expect(image).toBe("/images/maquis-hero.jpg");
    expect(image).not.toContain("..");
    expect(image).not.toContain("javascript:");
  });

  it("ignore les clés héritées du prototype", () => {
    expect(restaurantImage("constructor", "toString")).toBe(
      "/images/maquis-hero.jpg",
    );
    expect(restaurantImage("__proto__", "__proto__")).toBe(
      "/images/maquis-hero.jpg",
    );
  });
});
