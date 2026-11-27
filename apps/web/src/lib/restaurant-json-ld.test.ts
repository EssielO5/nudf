import { describe, expect, it } from "vitest";
import type { MenuResponse, Restaurant } from "@nudf/shared-types";
import {
  buildRestaurantJsonLd,
  serializeJsonLd,
} from "@/lib/restaurant-json-ld";

/**
 * JSON-LD public (#46) : restaurant et menu réels, sans note inventée ni
 * fuite du lien magique.
 */

const BASE = "https://nudutin.test";

function restaurant(overrides: Partial<Restaurant> = {}): Restaurant {
  return {
    id: 1,
    name: "Le Palais Béninois",
    slug: "le-palais-beninois",
    description: "Amiwo et poisson braisé.",
    phone: "+22921300000",
    email: "contact@example.test",
    address: "Rue 123",
    city: "Cotonou",
    country: "BJ",
    cuisine_type: "Béninoise",
    price_range: "3",
    delivery_fee: 0,
    cover_image: null,
    logo: null,
    opening_hours: null,
    rating_average: 4.9,
    rating_count: 999,
    views_count: 0,
    clicks_count: 0,
    is_verified: true,
    is_active: true,
    is_demo: true,
    card_variant: "standard",
    menu_variant: "sections",
    menu_updated_at: "2026-11-20T10:00:00.000000Z",
    freshness_days: 2,
    ...overrides,
  };
}

function menu(): MenuResponse {
  return {
    categories: [
      {
        category: {
          id: 1,
          name: "Entrées",
          description: null,
          display_order: 1,
        },
        dishes: [
          {
            id: 10,
            name: "Amiwo",
            description: "Pâte rouge au poulet.",
            price: 250000,
            image: null,
            ingredients: ["maïs", "poulet"],
            allergens: [],
            is_available: true,
            is_featured: false,
            preparation_time: 20,
          },
        ],
      },
    ],
  };
}

describe("buildRestaurantJsonLd", () => {
  it("décrit le restaurant et son menu sans note inventée", () => {
    const jsonLd = buildRestaurantJsonLd(
      {
        restaurant: restaurant(),
        menu: menu(),
        locale: "fr",
      },
      BASE,
    );

    expect(jsonLd["@context"]).toBe("https://schema.org");
    expect(jsonLd["@type"]).toBe("Restaurant");
    expect(jsonLd.name).toBe("Le Palais Béninois");
    expect(jsonLd.url).toBe(`${BASE}/fr/restaurants/le-palais-beninois`);
    expect(jsonLd.servesCuisine).toBe("Béninoise");
    expect(jsonLd.telephone).toBe("+22921300000");
    expect(jsonLd.address).toEqual({
      "@type": "PostalAddress",
      streetAddress: "Rue 123",
      addressLocality: "Cotonou",
      addressCountry: "BJ",
    });

    const serialized = serializeJsonLd(jsonLd);
    expect(serialized).toContain('"@type":"Menu"');
    expect(serialized).toContain('"@type":"MenuItem"');
    expect(serialized).toContain('"priceCurrency":"XOF"');
    expect(serialized).toContain('"price":"2500.00"');

    for (const forbidden of [
      "aggregateRating",
      "ratingValue",
      "reviewCount",
      "rating_average",
      "rating_count",
      "is_demo",
      "/r/",
      "signature",
      "expires",
    ]) {
      expect(serialized).not.toContain(forbidden);
    }
  });

  it("omet le menu quand il n'est pas fourni", () => {
    const jsonLd = buildRestaurantJsonLd(
      {
        restaurant: restaurant({ cuisine_type: null, address: null }),
        locale: "fr",
      },
      BASE,
    );

    expect(jsonLd.hasMenu).toBeUndefined();
    expect(jsonLd.servesCuisine).toBeUndefined();
    expect(jsonLd.address).toBeUndefined();
  });

  it("échappe le HTML pour empêcher la sortie du script", () => {
    const serialized = serializeJsonLd(
      buildRestaurantJsonLd(
        {
          restaurant: restaurant({
            name: 'Resto </script><script>alert("x")</script>',
          }),
          locale: "fr",
        },
        BASE,
      ),
    );

    expect(serialized).not.toContain("</script>");
    expect(serialized).toContain("\\u003c/script\\u003e");
  });
});
