import { describe, expect, it } from "vitest";
import { RestaurantMenuVariantSchema } from "@nudf/shared-types";
import { MENU_VARIANT_COMPONENTS } from "@/components/menu";

/**
 * Mapping fermé des variantes de menu (#50) : chaque valeur du contrat API
 * possède son rendu, aucun rendu n'est orphelin.
 */
describe("variantes de menu", () => {
  it("mappe chaque variante du contrat vers un composant", () => {
    const mapped = Object.keys(MENU_VARIANT_COMPONENTS).sort();
    const contract = [...RestaurantMenuVariantSchema.options].sort();

    expect(mapped).toEqual(contract);

    for (const variant of RestaurantMenuVariantSchema.options) {
      expect(MENU_VARIANT_COMPONENTS[variant]).toBeTypeOf("function");
    }

    expect(
      new Set(Object.values(MENU_VARIANT_COMPONENTS)).size,
      "Chaque variante doit garder son propre rendu.",
    ).toBe(3);
  });
});
