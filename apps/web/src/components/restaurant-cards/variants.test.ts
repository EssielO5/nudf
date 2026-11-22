import { describe, expect, it } from "vitest";
import { RestaurantCardVariantSchema } from "@nudf/shared-types";
import { RESTAURANT_CARD_COMPONENTS } from "@/components/restaurant-cards";

/**
 * Mapping fermé des variantes de fiche (#50) : chaque valeur du contrat API
 * possède son composant, aucun composant n'est orphelin.
 */
describe("variantes de fiche", () => {
  it("mappe chaque variante du contrat vers un composant", () => {
    const mapped = Object.keys(RESTAURANT_CARD_COMPONENTS).sort();
    const contract = [...RestaurantCardVariantSchema.options].sort();

    expect(mapped).toEqual(contract);

    for (const variant of RestaurantCardVariantSchema.options) {
      expect(RESTAURANT_CARD_COMPONENTS[variant]).toBeTypeOf("function");
    }

    expect(
      new Set(Object.values(RESTAURANT_CARD_COMPONENTS)).size,
      "Chaque variante doit garder son propre composant.",
    ).toBe(3);
  });
});
