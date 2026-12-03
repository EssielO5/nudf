import { describe, expect, it } from "vitest";
import {
  RESTAURANT_OPTIONS_LIMIT,
  parseRestaurantSearch,
  restaurantOptionsParams,
} from "./admin-orders-filters";

describe("recherche du filtre restaurant (#80)", () => {
  it("rogne la saisie et ignore le vide", () => {
    expect(parseRestaurantSearch("  Chez Awa ")).toBe("Chez Awa");
    expect(parseRestaurantSearch("   ")).toBeUndefined();
    expect(parseRestaurantSearch(undefined)).toBeUndefined();
  });

  it("ignore une saisie plus longue que le plafond de l'API", () => {
    expect(parseRestaurantSearch("a".repeat(100))).toHaveLength(100);
    expect(parseRestaurantSearch("a".repeat(101))).toBeUndefined();
  });

  it("borne toujours la liste et garde la fiche sélectionnée", () => {
    expect(restaurantOptionsParams(undefined, undefined)).toEqual({
      limit: RESTAURANT_OPTIONS_LIMIT,
    });
    expect(restaurantOptionsParams("awa", 4756)).toEqual({
      limit: RESTAURANT_OPTIONS_LIMIT,
      q: "awa",
      restaurant_id: 4756,
    });
  });
});
