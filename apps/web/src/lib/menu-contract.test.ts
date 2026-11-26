import { describe, expect, it } from "vitest";
import {
  MenuCategoryPayloadSchema,
  MenuDishPayloadSchema,
  RestaurantMenuResponseSchema,
  RestaurantMenuVerifyResponseSchema,
} from "@nudf/shared-types";

/**
 * Contrat du menu restaurateur connecté (ticket #62).
 *
 * Le menu privé porte les plats indisponibles et l'identifiant de catégorie ;
 * les charges utiles d'écriture refusent un prix négatif ou une liste trop
 * longue avant tout appel réseau.
 */

const dish = {
  id: 41,
  category_id: 7,
  name: "Riz au gras",
  description: "Riz mijoté à la tomate.",
  price: 250000,
  image: null,
  ingredients: ["riz", "tomate"],
  allergens: ["gluten"],
  is_available: true,
  is_featured: false,
  preparation_time: 25,
};

const menu = {
  restaurant: { id: 3, name: "Chez Awa", slug: "chez-awa" },
  menu_updated_at: "2026-11-26T10:00:00+00:00",
  freshness_days: 0,
  categories: [
    {
      category: {
        id: 7,
        name: "Plats",
        description: null,
        display_order: 0,
      },
      dishes: [dish],
    },
    {
      category: null,
      dishes: [{ ...dish, id: 42, category_id: null, name: "Plat sans catégorie" }],
    },
  ],
};

describe("contrat du menu restaurateur", () => {
  it("accepte un menu complet avec un plat sans catégorie", () => {
    const parsed = RestaurantMenuResponseSchema.parse(menu);

    expect(parsed.categories[0]?.dishes[0]?.category_id).toBe(7);
    expect(parsed.categories[1]?.category).toBeNull();
    expect(parsed.freshness_days).toBe(0);
  });

  it("refuse un menu sans identifiant de catégorie sur un plat", () => {
    const withoutCategoryId = {
      ...menu,
      categories: [
        {
          ...menu.categories[0],
          dishes: [{ ...dish, category_id: undefined }],
        },
      ],
    };

    expect(() => RestaurantMenuResponseSchema.parse(withoutCategoryId)).toThrow();
  });

  it("accepte une vérification datée", () => {
    expect(
      RestaurantMenuVerifyResponseSchema.parse({
        menu_updated_at: "2026-11-26T10:00:00+00:00",
        freshness_days: 0,
      }).freshness_days,
    ).toBe(0);
  });
});

describe("charges utiles du menu", () => {
  it("accepte une catégorie et un plat valides", () => {
    expect(
      MenuCategoryPayloadSchema.safeParse({
        name: "Desserts",
        description: null,
      }).success,
    ).toBe(true);

    expect(
      MenuDishPayloadSchema.safeParse({
        category_id: 7,
        name: "Riz au gras",
        description: "Riz mijoté.",
        price: 250000,
        ingredients: ["riz"],
        allergens: ["gluten"],
        is_available: true,
        is_featured: false,
        preparation_time: 25,
      }).success,
    ).toBe(true);
  });

  it("refuse un prix négatif et un nom trop court", () => {
    const result = MenuDishPayloadSchema.safeParse({
      category_id: 7,
      name: "x",
      description: null,
      price: -1,
      ingredients: [],
      allergens: [],
      is_available: true,
      is_featured: false,
      preparation_time: null,
    });

    expect(result.success).toBe(false);
    if (result.success) {
      return;
    }

    const paths = result.error.issues.map((issue) => issue.path.join("."));
    expect(paths).toContain("name");
    expect(paths).toContain("price");
  });

  it("refuse une catégorie absente de la charge utile", () => {
    expect(
      MenuCategoryPayloadSchema.safeParse({ name: "Desserts" }).success,
    ).toBe(false);
  });

  it("refuse un code allergène inconnu", () => {
    const result = MenuDishPayloadSchema.safeParse({
      category_id: 7,
      name: "Riz au gras",
      description: null,
      price: 250000,
      ingredients: ["riz"],
      allergens: ["inconnu"],
      is_available: true,
      is_featured: false,
      preparation_time: null,
    });

    expect(result.success).toBe(false);
    if (result.success) {
      return;
    }
    expect(result.error.issues[0]?.path).toEqual(["allergens", 0]);
  });
});
