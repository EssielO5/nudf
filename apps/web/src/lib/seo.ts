import type { MenuResponse, Restaurant } from "@nudf/shared-types";

/**
 * Socle SEO public (#46) : URL absolues, canonical, pagination, sitemap et
 * JSON-LD. Module pur (aucune dépendance Next), vérifié par Vitest.
 */

export const DEFAULT_SITE_URL = "http://localhost:3000";

export type SiteEnv = Record<string, string | undefined>;

/** URL publique du site, configurée par `NEXT_PUBLIC_SITE_URL`. */
export function siteUrlFromEnv(env: SiteEnv = process.env): string {
  const configured = env.NEXT_PUBLIC_SITE_URL?.trim();
  if (configured === undefined || configured === "") {
    return DEFAULT_SITE_URL;
  }
  return configured.replace(/\/+$/, "");
}

/** Chemin public rendu absolu sur le site. */
export function absoluteUrl(
  path: string,
  base: string = siteUrlFromEnv(),
): string {
  const normalized = path.startsWith("/") ? path : `/${path}`;
  return new URL(normalized, `${base.replace(/\/+$/, "")}/`).toString();
}

/** Sérialise des paramètres triés : même entrée, même chaîne. */
export function stableQueryString(params: Record<string, string>): string {
  return Object.entries(params)
    .filter(([, value]) => value !== "")
    .sort(([left], [right]) => (left < right ? -1 : left > right ? 1 : 0))
    .map(
      ([key, value]) =>
        `${encodeURIComponent(key)}=${encodeURIComponent(value)}`,
    )
    .join("&");
}

function listUrl(
  locale: string,
  params: Record<string, string>,
  page: number | undefined,
  base: string,
): string {
  const effective: Record<string, string> = {};
  for (const [key, value] of Object.entries(params)) {
    if (key !== "page") {
      effective[key] = value;
    }
  }
  if (page !== undefined) {
    effective.page = String(page);
  }

  const query = stableQueryString(effective);
  return absoluteUrl(
    `/${locale}/restaurants${query === "" ? "" : `?${query}`}`,
    base,
  );
}

export interface ListUrlOptions {
  locale: string;
  /** Paramètres utiles déjà bornés (filtres, tri, per_page). */
  params: Record<string, string>;
  /** Page effective ; la première page reste sans `page=` dans le canonical. */
  page: number;
}

/** Canonical absolu d'une page de liste. */
export function restaurantListUrl(
  { locale, params, page }: ListUrlOptions,
  base: string = siteUrlFromEnv(),
): string {
  return listUrl(locale, params, page > 1 ? page : undefined, base);
}

/** URL absolue d'une fiche publique. */
export function restaurantDetailUrl(
  locale: string,
  slug: string,
  base: string = siteUrlFromEnv(),
): string {
  return absoluteUrl(
    `/${locale}/restaurants/${encodeURIComponent(slug)}`,
    base,
  );
}

export interface PaginationOptions {
  locale: string;
  params: Record<string, string>;
  currentPage: number;
  lastPage: number;
}

export interface PaginationLinks {
  previous: string | null;
  next: string | null;
}

/** Liens `rel=prev`/`rel=next` de la liste, en URLs absolues web. */
export function paginationLinks(
  { locale, params, currentPage, lastPage }: PaginationOptions,
  base: string = siteUrlFromEnv(),
): PaginationLinks {
  return {
    previous:
      currentPage > 1
        ? listUrl(locale, params, currentPage - 1, base)
        : null,
    next:
      currentPage < lastPage
        ? listUrl(locale, params, currentPage + 1, base)
        : null,
  };
}

export interface SitemapRestaurant {
  slug: string;
  menu_updated_at: string | null;
}

export interface SitemapEntry {
  url: string;
  lastModified?: Date;
  changeFrequency?: "daily" | "weekly" | "monthly";
  priority?: number;
}

const SITEMAP_SLUG = /^[A-Za-z0-9-]+$/;

function lastModified(value: string | null): Date | undefined {
  if (value === null) {
    return undefined;
  }
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? undefined : date;
}

/**
 * Entrées du sitemap : accueil, liste non filtrée et fiches actives.
 * Aucun lien magique, aucune route admin, aucun `?fresh=1`.
 */
export function buildSitemapEntries(
  locale: string,
  restaurants: readonly SitemapRestaurant[],
  base: string = siteUrlFromEnv(),
): SitemapEntry[] {
  const entries: SitemapEntry[] = [
    {
      url: absoluteUrl(`/${locale}`, base),
      changeFrequency: "daily",
      priority: 1,
    },
    {
      url: restaurantListUrl({ locale, params: {}, page: 1 }, base),
      changeFrequency: "daily",
      priority: 0.9,
    },
  ];

  const seen = new Set<string>();
  for (const restaurant of restaurants) {
    if (
      !SITEMAP_SLUG.test(restaurant.slug) ||
      seen.has(restaurant.slug)
    ) {
      continue;
    }
    seen.add(restaurant.slug);

    entries.push({
      url: restaurantDetailUrl(locale, restaurant.slug, base),
      lastModified: lastModified(restaurant.menu_updated_at),
      changeFrequency: "weekly",
      priority: 0.7,
    });
  }

  return entries;
}

export interface RestaurantJsonLdOptions {
  restaurant: Restaurant;
  menu?: MenuResponse;
  locale: string;
}

function priceOffer(price: number): Record<string, unknown> {
  return {
    "@type": "Offer",
    price: (price / 100).toFixed(2),
    priceCurrency: "XOF",
  };
}

function menuJsonLd(menu: MenuResponse): Record<string, unknown> {
  return {
    "@type": "Menu",
    hasMenuSection: menu.categories.map(({ category, dishes }) => ({
      "@type": "MenuSection",
      name: category.name,
      hasMenuItem: dishes.map((dish) => ({
        "@type": "MenuItem",
        name: dish.name,
        ...(dish.description !== null
          ? { description: dish.description }
          : {}),
        offers: priceOffer(dish.price),
      })),
    })),
  };
}

/**
 * JSON-LD honnête de la fiche : restaurant public + menu, sans
 * `aggregateRating` (les notes de démonstration ne sont pas des avis réels).
 * Aucun champ du lien magique n'entre ici.
 */
export function buildRestaurantJsonLd(
  { restaurant, menu, locale }: RestaurantJsonLdOptions,
  base: string = siteUrlFromEnv(),
): Record<string, unknown> {
  return {
    "@context": "https://schema.org",
    "@type": "Restaurant",
    name: restaurant.name,
    url: restaurantDetailUrl(locale, restaurant.slug, base),
    ...(restaurant.cuisine_type !== null
      ? { servesCuisine: restaurant.cuisine_type }
      : {}),
    ...(restaurant.address !== null
      ? {
          address: {
            "@type": "PostalAddress",
            streetAddress: restaurant.address,
            ...(restaurant.city !== null
              ? { addressLocality: restaurant.city }
              : {}),
            addressCountry: restaurant.country,
          },
        }
      : {}),
    ...(restaurant.phone !== null
      ? { telephone: restaurant.phone }
      : {}),
    ...(menu !== undefined ? { hasMenu: menuJsonLd(menu) } : {}),
  };
}

/**
 * Sérialise un JSON-LD sans laisser `</script>` sortir de la balise
 * (XSS stocké via un nom de restaurant ou de plat).
 */
export function serializeJsonLd(value: unknown): string {
  return JSON.stringify(value).replace(
    /[<>&\u2028\u2029]/g,
    (character) =>
      `\\u${character.charCodeAt(0).toString(16).padStart(4, "0")}`,
  );
}
