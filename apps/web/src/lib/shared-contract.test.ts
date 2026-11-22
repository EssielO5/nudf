import { describe, expect, it } from "vitest";
import {
  OpeningHoursSchema,
  RestaurantListResponseSchema,
  RestaurantSchema,
} from "@nudf/shared-types";

/**
 * Contrat partagé après le passage à zod 4 (#41) : `z.record` exige
 * désormais la clé et la valeur, et la validation des réponses API doit
 * rester identique. Ces tests couvrent le schéma modifié et un refus.
 */
describe("contrat partagé zod 4", () => {
  it("valide les horaires indexés par jour", () => {
    const parsed = OpeningHoursSchema.parse({
      lundi: { open: "11:00", close: "22:00" },
      mardi: { open: null, close: null },
    });

    expect(parsed.lundi).toEqual({ open: "11:00", close: "22:00" });
  });

  it("refuse une réponse de liste sans méta de pagination", () => {
    expect(() => RestaurantListResponseSchema.parse({ data: [] })).toThrow();
  });

  it("applique les variantes sûres quand une ancienne API les omet", () => {
    expect(RestaurantSchema.shape.card_variant.parse(undefined)).toBe(
      "standard",
    );
    expect(RestaurantSchema.shape.menu_variant.parse(undefined)).toBe(
      "sections",
    );
  });
});
