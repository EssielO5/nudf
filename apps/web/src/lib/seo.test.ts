import { afterEach, describe, expect, it } from "vitest";
import {
  absoluteUrl,
  paginationLinks,
  publicPageMetadata,
  restaurantDetailUrl,
  restaurantListUrl,
  siteUrlFromEnv,
} from "@/lib/seo";

/**
 * Socle SEO public (#46) : constructeurs d'URL, canonical, pagination et
 * métadonnées communes. Modules purs, sans Next ni API.
 */

const BASE = "https://nudutin.test";

afterEach(() => {
  delete process.env.NEXT_PUBLIC_SITE_URL;
});

describe("siteUrlFromEnv", () => {
  it("retombe sur le serveur local sans configuration", () => {
    expect(siteUrlFromEnv({})).toBe("http://localhost:3000");
  });

  it("lit NEXT_PUBLIC_SITE_URL et retire les slashs finaux", () => {
    expect(
      siteUrlFromEnv({ NEXT_PUBLIC_SITE_URL: "https://nudutin.bj//" }),
    ).toBe("https://nudutin.bj");
  });

  it("ignore une valeur vide", () => {
    expect(siteUrlFromEnv({ NEXT_PUBLIC_SITE_URL: "   " })).toBe(
      "http://localhost:3000",
    );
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
      previous: `${BASE}/fr/restaurants?per_page=5&sort=name`,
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
      previous: `${BASE}/fr/restaurants`,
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

describe("publicPageMetadata", () => {
  it("assemble canonical et Open Graph cohérents", () => {
    const canonical = `${BASE}/fr/restaurants`;

    expect(
      publicPageMetadata({
        title: "Restaurants",
        description: "Les tables du quartier.",
        canonical,
      }),
    ).toMatchObject({
      title: "Restaurants",
      description: "Les tables du quartier.",
      alternates: { canonical },
      openGraph: {
        title: "Restaurants",
        description: "Les tables du quartier.",
        url: canonical,
        siteName: "Nùdutin",
        type: "website",
        locale: "fr_FR",
      },
    });
  });

  it("omet canonical et og:url quand la page n'existe pas", () => {
    expect(
      publicPageMetadata({
        title: "Page introuvable",
        description: "Cette page n'existe pas.",
      }),
    ).toMatchObject({
      title: "Page introuvable",
      description: "Cette page n'existe pas.",
      openGraph: {
        title: "Page introuvable",
        description: "Cette page n'existe pas.",
        siteName: "Nùdutin",
        type: "website",
      },
    });
    expect(
      publicPageMetadata({
        title: "Page introuvable",
        description: "Cette page n'existe pas.",
      }).alternates,
    ).toBeUndefined();
  });
});
