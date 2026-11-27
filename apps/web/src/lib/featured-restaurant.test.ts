import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import type { Dish, MenuResponse, Restaurant } from "@nudf/shared-types";

const mocks = vi.hoisted(() => ({
  apiGet: vi.fn(),
  getRestaurantMenu: vi.fn(),
}));

vi.mock("react", () => ({
  // React 18 ne fournit pas `cache` hors contexte RSC : on l'identifie.
  cache: <T>(fn: T): T => fn,
}));

vi.mock("@/lib/api-client", () => ({ apiGet: mocks.apiGet }));
vi.mock("@/lib/restaurants", () => ({
  getRestaurantMenu: mocks.getRestaurantMenu,
}));

import {
  getHomeSpotlight,
  pickFeaturedRestaurant,
  rankRestaurants,
  resolveFeaturedRestaurant,
} from "@/lib/featured-restaurant";

function restaurant(
  id: number,
  overrides: Partial<Restaurant> = {},
): Restaurant {
  return {
    id,
    name: `Resto ${id}`,
    slug: `resto-${id}`,
    description: `Description ${id}`,
    phone: null,
    email: null,
    address: null,
    city: "Cotonou",
    country: "Bénin",
    cuisine_type: "Béninoise",
    price_range: null,
    delivery_fee: 0,
    cover_image: null,
    logo: null,
    opening_hours: null,
    rating_average: 4,
    rating_count: 1,
    views_count: 0,
    clicks_count: 0,
    is_verified: true,
    is_active: true,
    is_demo: true,
    card_variant: "standard",
    menu_variant: "sections",
    menu_updated_at: null,
    freshness_days: 1,
    ...overrides,
  };
}

function dish(id: number, name: string, overrides: Partial<Dish> = {}): Dish {
  return {
    id,
    name,
    description: null,
    price: 2500,
    image: null,
    ingredients: [],
    allergens: [],
    is_available: true,
    is_featured: false,
    preparation_time: null,
    ...overrides,
  };
}

function menuWith(dishes: readonly Dish[]): MenuResponse {
  return {
    categories: [
      {
        category: {
          id: 1,
          name: "Plats",
          description: null,
          display_order: 1,
        },
        dishes: [...dishes],
      },
    ],
  };
}

afterEach(() => {
  vi.restoreAllMocks();
});

beforeEach(() => {
  mocks.apiGet.mockReset();
  mocks.getRestaurantMenu.mockReset();
});

describe("rankRestaurants", () => {
  it("classe par coordonnées publiques, puis note, puis ordre de l'API", () => {
    const deuxContacts = restaurant(1, {
      phone: "+22921300000",
      email: "contact@resto1.bj",
    });
    const unContactBienNote = restaurant(2, {
      address: "Rue 12",
      rating_average: 4.9,
    });
    const premierExAequo = restaurant(3, {
      address: "Rue 12",
      rating_average: 4.9,
    });
    const sansContact = restaurant(4, { rating_average: 5 });

    const ranked = rankRestaurants([
      sansContact,
      unContactBienNote,
      deuxContacts,
      premierExAequo,
    ]);

    expect(ranked.map(({ id }) => id)).toEqual([1, 2, 3, 4]);
  });

  it("conserve le premier ex aequo et ne modifie pas la liste reçue", () => {
    const first = restaurant(1, { rating_average: 4.2 });
    const second = restaurant(2, { rating_average: 4.2 });
    const input = [first, second];

    const ranked = rankRestaurants(input);

    expect(ranked.map(({ id }) => id)).toEqual([1, 2]);
    expect(input[0]).toBe(first);
    expect(input[1]).toBe(second);
    expect(rankRestaurants([second, first]).map(({ id }) => id)).toEqual([
      2, 1,
    ]);
  });

  it("pickFeaturedRestaurant renvoie le premier du classement", () => {
    const ranked = rankRestaurants([
      restaurant(1),
      restaurant(2, { phone: "+22921300000" }),
      restaurant(3, { phone: "+22921300000", email: "a@b.c" }),
    ]);

    expect(pickFeaturedRestaurant(ranked)?.id).toBe(3);
  });
});

describe("resolveFeaturedRestaurant", () => {
  it("saute une table dont le menu échoue et retient la suivante", async () => {
    const first = restaurant(1);
    const second = restaurant(2);
    const loadMenu = vi.fn(async (slug: string) => {
      if (slug === first.slug) {
        throw new Error("503 menu indisponible");
      }
      return menuWith([dish(10, "Attiéké")]);
    });
    const errorSpy = vi.spyOn(console, "error").mockImplementation(() => {});

    const featured = await resolveFeaturedRestaurant(
      [first, second],
      loadMenu,
    );

    expect(featured?.restaurant.id).toBe(2);
    expect(featured?.dishes.map(({ name }) => name)).toEqual(["Attiéké"]);
    expect(loadMenu).toHaveBeenCalledTimes(2);
    expect(errorSpy).toHaveBeenCalledWith(
      expect.stringContaining(first.slug),
      expect.any(Error),
    );
  });

  it("traite un menu sans plat disponible comme inexploitable", async () => {
    const first = restaurant(1);
    const second = restaurant(2);
    const loadMenu = vi
      .fn()
      .mockResolvedValueOnce(
        menuWith([dish(1, "Rupture", { is_available: false })]),
      )
      .mockResolvedValueOnce(menuWith([dish(2, "Attiéké")]));

    const featured = await resolveFeaturedRestaurant(
      [first, second],
      loadMenu,
    );

    expect(featured?.restaurant.id).toBe(2);
    expect(featured?.dishes.map(({ name }) => name)).toEqual(["Attiéké"]);
    expect(loadMenu).toHaveBeenCalledTimes(2);
  });

  it("essaie au plus trois tables puis retombe sur la première", async () => {
    const candidates = [1, 2, 3, 4].map((id) => restaurant(id));
    const loadMenu = vi.fn(async (slug: string) => {
      throw new Error(`menu KO ${slug}`);
    });
    vi.spyOn(console, "error").mockImplementation(() => {});

    const featured = await resolveFeaturedRestaurant(candidates, loadMenu);

    expect(loadMenu).toHaveBeenCalledTimes(3);
    expect(loadMenu.mock.calls.map(([slug]) => slug)).toEqual([
      "resto-1",
      "resto-2",
      "resto-3",
    ]);
    expect(featured?.restaurant.id).toBe(1);
    expect(featured?.dishes).toEqual([]);
  });

  it("s'arrête dès la première table exploitable", async () => {
    const candidates = [1, 2, 3].map((id) => restaurant(id));
    const loadMenu = vi.fn(async () => menuWith([dish(7, "Pâte")]));

    const featured = await resolveFeaturedRestaurant(candidates, loadMenu);

    expect(featured?.restaurant.id).toBe(1);
    expect(featured?.dishes.map(({ name }) => name)).toEqual(["Pâte"]);
    expect(loadMenu).toHaveBeenCalledTimes(1);
  });

  it("sans table exploitable, garde la première et ne fabrique aucun plat", async () => {
    const first = restaurant(1);
    const second = restaurant(2);
    const loadMenu = vi.fn(async () => menuWith([]));

    const featured = await resolveFeaturedRestaurant(
      [first, second],
      loadMenu,
    );

    expect(featured?.restaurant.id).toBe(1);
    expect(featured?.dishes).toEqual([]);
    expect(loadMenu).toHaveBeenCalledTimes(2);
  });

  it("renvoie null quand la liste fraîche est vide", async () => {
    const loadMenu = vi.fn();

    await expect(resolveFeaturedRestaurant([], loadMenu)).resolves.toBeNull();
    expect(loadMenu).not.toHaveBeenCalled();
  });
});

describe("getHomeSpotlight", () => {
  it("garde freshMenuCount = meta.total et applique la règle de saut", async () => {
    mocks.apiGet.mockResolvedValue({
      data: [restaurant(1), restaurant(2)],
      meta: {
        current_page: 1,
        total: 4,
        per_page: 100,
        last_page: 1,
        prev: null,
        next: null,
      },
    });
    mocks.getRestaurantMenu
      .mockResolvedValueOnce(menuWith([]))
      .mockResolvedValueOnce(menuWith([dish(11, "Attiéké")]));

    const spotlight = await getHomeSpotlight();

    expect(mocks.apiGet).toHaveBeenCalledWith("/restaurants", {
      fresh: 1,
      per_page: 100,
    });
    expect(spotlight.freshMenuCount).toBe(4);
    expect(spotlight.featured?.restaurant.id).toBe(2);
    expect(spotlight.featured?.dishes.map(({ name }) => name)).toEqual([
      "Attiéké",
    ]);
  });

  it("liste fraîche vide : compteur zéro et aucune carte, sans appel de menu", async () => {
    mocks.apiGet.mockResolvedValue({
      data: [],
      meta: {
        current_page: 1,
        total: 0,
        per_page: 100,
        last_page: 1,
        prev: null,
        next: null,
      },
    });

    const spotlight = await getHomeSpotlight();

    expect(spotlight).toEqual({ freshMenuCount: 0, featured: null });
    expect(mocks.getRestaurantMenu).not.toHaveBeenCalled();
  });
});
