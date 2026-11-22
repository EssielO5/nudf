import type { Metadata } from "next";

/**
 * Socle SEO public (#46) : URL absolues, canonical, pagination et
 * métadonnées partagées. Module pur, vérifié par Vitest.
 */

export const DEFAULT_SITE_URL = "http://localhost:3000";
export const SITE_NAME = "Nùdutin";
export const OPEN_GRAPH_LOCALE = "fr_FR";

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
        ? listUrl(
            locale,
            params,
            currentPage - 1 === 1 ? undefined : currentPage - 1,
            base,
          )
        : null,
    next:
      currentPage < lastPage
        ? listUrl(locale, params, currentPage + 1, base)
        : null,
  };
}

export interface PageMetadataInput {
  title: string;
  description: string;
  /** Canonical absolu ; absent sur un 404 ou une erreur de chargement. */
  canonical?: string | null;
}

/**
 * Métadonnées communes des pages publiques : title, description, canonical
 * et Open Graph cohérents. Les pages ajoutent ensuite robots ou pagination.
 */
export function publicPageMetadata({
  title,
  description,
  canonical,
}: PageMetadataInput): Metadata {
  const hasCanonical =
    canonical !== undefined && canonical !== null && canonical !== "";

  return {
    title,
    description,
    ...(hasCanonical ? { alternates: { canonical } } : {}),
    openGraph: {
      title,
      description,
      siteName: SITE_NAME,
      type: "website",
      locale: OPEN_GRAPH_LOCALE,
      ...(hasCanonical ? { url: canonical } : {}),
    },
  };
}
