import { afterEach, describe, expect, it } from "vitest";
import type { MenuResponse, Restaurant } from "@nudf/shared-types";
import {
  absoluteUrl,
  buildRestaurantJsonLd,
  buildSitemapEntries,
  paginationLinks,
  restaurantDetailUrl,
  restaurantListUrl,
  serializeJsonLd,
  siteUrlFromEnv,
} from "@/lib/seo";
import { readRestaurantListState } from "@/lib/list-state";

/**
 * Socle SEO public (#46) : constructeurs d'URL, canonical, pagination,
 * sitemap et JSON-LD. Modules purs, sans Next ni API.
 */

const BASE = "https://nudutin.test";

afterEach(() => {
  delete process.env.NEXT_PUBLIC_SITE_URL;
});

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
    cover_image: null,
    logo: null,
    opening_hours: null,
    rating_average: 4.9,
    rating_count: 999,
    views_count: 0,
    clicks_count: 0,
    is_verified: true,
    is_active: true,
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

describe("siteUrlFromEnv", () => {
  it("retombe sur le serveur local sans configuration", () => {
    expect(siteUrlFromEnv({})).toBe("http://localhost:3000");
  });

  it("lit NEXT_PUBLIC_SITE_URL et retire les slashs finaux", () => {
    expect(
      siteUrlFromEnv({ NEXT_PUBLIC_SITE_URL: "https://nudutin.bj//" }),
    ).toBe("https://nudutin.bj");
  });
});

describe("absoluteUrl", () => {
  it("rend une URL absolue stable", () => {
    expect(absoluteUrl("/fr/restaurants", BASE)).toBe(
      "https://nudutin.test/fr/restaurants",
    );
  });

  it("accepte un chemin sans slash initial et un base avec slash", () => {
    expect(absoluteUrl("fr", `${BASE}/`)).toBe("https://nudutin.test/fr");
  });
});

describe("restaurantListUrl", () => {
  it("produit un canonical absolu sans page sur la première page", () => {
    expect(
      restaurantListUrl(
        {
          locale: "fr",
          params: { sort: "name", cuisine_type: "Béninoise", per_page: "5" },
          page: 1,
        },
        BASE,
      ),
    ).toBe(
      `${BASE}/fr/restaurants?cuisine_type=B%C3%A9ninoise&per_page=5&sort=name`,
    );
  });

  it("ajoute la page et garde les paramètres stables", () => {
    expect(
      restaurantListUrl(
        {
          locale: "fr",
          params: { sort: "name", per_page: "5" },
          page: 2,
        },
        BASE,
      ),
    ).toBe(`${BASE}/fr/restaurants?page=2&per_page=5&sort=name`);
  });

  it("ignore les valeurs vides", () => {
    expect(
      restaurantListUrl(
        { locale: "fr", params: { city: "", sort: "name" }, page: 1 },
        BASE,
      ),
    ).toBe(`${BASE}/fr/restaurants?sort=name`);
  });

  it("garde fresh=1 dans le canonical de la page noindex", () => {
    expect(
      restaurantListUrl(
        { locale: "fr", params: { fresh: "1" }, page: 1 },
        BASE,
      ),
    ).toBe(`${BASE}/fr/restaurants?fresh=1`);
  });
});

describe("restaurantDetailUrl", () => {
  it("encode le slug et reste une URL absolue", () => {
    expect(restaurantDetailUrl("fr", "le-palais-beninois", BASE)).toBe(
      `${BASE}/fr/restaurants/le-palais-beninois`,
    );
    expect(restaurantDetailUrl("fr", "a/b", BASE)).toBe(
      `${BASE}/fr/restaurants/a%2Fb`,
    );
  });
});

describe("paginationLinks", () => {
  it("expose prev et next sur une page intermédiaire", () => {
    expect(
      paginationLinks(
        {
          locale: "fr",
          params: { per_page: "5", sort: "name" },
          currentPage: 2,
          lastPage: 3,
        },
        BASE,
      ),
    ).toEqual({
      previous: `${BASE}/fr/restaurants?page=1&per_page=5&sort=name`,
      next: `${BASE}/fr/restaurants?page=3&per_page=5&sort=name`,
    });
  });

  it("n'expose pas de prev en première page", () => {
    expect(
      paginationLinks(
        { locale: "fr", params: {}, currentPage: 1, lastPage: 2 },
        BASE,
      ),
    ).toEqual({
      previous: null,
      next: `${BASE}/fr/restaurants?page=2`,
    });
  });

  it("n'expose pas de next en dernière page", () => {
    expect(
      paginationLinks(
        { locale: "fr", params: {}, currentPage: 2, lastPage: 2 },
        BASE,
      ),
    ).toEqual({
      previous: `${BASE}/fr/restaurants?page=1`,
      next: null,
    });
  });

  it("ne produit aucun lien sur une liste d'une page", () => {
    expect(
      paginationLinks(
        { locale: "fr", params: {}, currentPage: 1, lastPage: 1 },
        BASE,
      ),
    ).toEqual({ previous: null, next: null });
  });
});

describe("buildSitemapEntries", () => {
  it("liste l'accueil, la liste et les fiches actives", () => {
    const entries = buildSitemapEntries(
      "fr",
      [
        {
          slug: "le-palais-beninois",
          menu_updated_at: "2026-11-20T10:00:00.000000Z",
        },
        { slug: "pasta-paradise", menu_updated_at: null },
      ],
      BASE,
    );

    expect(entries.map((entry) => entry.url)).toEqual([
      `${BASE}/fr`,
      `${BASE}/fr/restaurants`,
      `${BASE}/fr/restaurants/le-palais-beninois`,
      `${BASE}/fr/restaurants/pasta-paradise`,
    ]);
    expect(entries[2]?.lastModified).toEqual(
      new Date("2026-11-20T10:00:00.000000Z"),
    );
    expect(entries[3]?.lastModified).toBeUndefined();
  });

  it("n'inclut ni lien magique, ni admin, ni fresh, ni paramètre", () => {
    const entries = buildSitemapEntries(
      "fr",
      [{ slug: "le-palais-beninois", menu_updated_at: null }],
      BASE,
    );
    const urls = entries.map((entry) => entry.url).join("\n");

    expect(urls).not.toContain("/r/");
    expect(urls).not.toContain("signature");
    expect(urls).not.toContain("/admin");
    expect(urls).not.toContain("fresh=1");
    expect(urls).not.toContain("?");
  });

  it("écarte les slugs invalides et les doublons", () => {
    const entries = buildSitemapEntries(
      "fr",
      [
        { slug: "pasta-paradise", menu_updated_at: null },
        { slug: "pasta-paradise", menu_updated_at: null },
        { slug: "../r/magic", menu_updated_at: null },
        { slug: "signature=abc", menu_updated_at: null },
        { slug: "", menu_updated_at: null },
      ],
      BASE,
    );

    expect(entries).toHaveLength(3);
    expect(entries[2]?.url).toBe(`${BASE}/fr/restaurants/pasta-paradise`);
  });
});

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

describe("readRestaurantListState", () => {
  it("applique la taille de page web et ne rejoue que les params connus", () => {
    const state = readRestaurantListState({
      per_page: "999",
      cuisine_type: ["Béninoise", "Italienne"],
      fresh: "1",
      utm_source: "newsletter",
    });

    expect(state.perPage).toBe(24);
    expect(state.params).toEqual({
      cuisine_type: "Béninoise",
      fresh: "1",
      per_page: "24",
    });
    expect(state.apiQuery).toBe(
      "?cuisine_type=B%C3%A9ninoise&fresh=1&per_page=24",
    );
  });

  it("envoie toujours la taille de page effective à l'API", () => {
    const state = readRestaurantListState({});

    expect(state.perPage).toBe(12);
    expect(state.params).toEqual({});
    expect(state.apiQuery).toBe("?per_page=12");
  });

  it("transmet une page valide et ignore une page invalide", () => {
    expect(readRestaurantListState({ page: "2" }).apiQuery).toBe(
      "?page=2&per_page=12",
    );
    expect(readRestaurantListState({ page: "abc" }).apiQuery).toBe(
      "?per_page=12",
    );
    expect(readRestaurantListState({ page: "0" }).apiQuery).toBe(
      "?per_page=12",
    );
  });
});
