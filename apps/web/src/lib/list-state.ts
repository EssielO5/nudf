import { readPerPage } from "@/lib/pagination";
import { firstQuery } from "@/lib/search-params";
import { stableQueryString } from "@/lib/seo";

/**
 * État d'une page de liste : params rejoués dans les liens et requête API.
 * Partagé par la page et `generateMetadata` pour que le canonical, la
 * pagination et la requête restent identiques.
 */

export const RESTAURANT_LIST_PARAM_KEYS = [
  "lat",
  "lng",
  "radius",
  "cuisine_type",
  "price_range",
  "city",
  "fresh",
  "sort",
] as const;

export type SearchParams = Record<
  string,
  string | string[] | undefined
>;

export interface RestaurantListState {
  /** Paramètres utiles de l'URL, bornés et sans clé inconnue. */
  params: Record<string, string>;
  /** Requête API `?…` déterministe (taille de page effective incluse). */
  apiQuery: string;
}

const FRESH_TRUE = new Set(["1", "true", "on", "yes"]);

/**
 * Valeur `fresh` interprétée comme vrai par l'API (FILTER_VALIDATE_BOOLEAN).
 * Sert à passer la page correspondante en noindex.
 */
export function isFreshFilter(value: string | undefined): boolean {
  if (value === undefined) {
    return false;
  }
  return FRESH_TRUE.has(value.trim().toLowerCase());
}

export function readRestaurantListState(
  searchParams: SearchParams,
): RestaurantListState {
  const rawPerPage = firstQuery(searchParams.per_page);
  const perPage = readPerPage(rawPerPage);

  const params: Record<string, string> = {};
  if (rawPerPage !== undefined) {
    params.per_page = String(perPage);
  }
  for (const key of RESTAURANT_LIST_PARAM_KEYS) {
    const value = firstQuery(searchParams[key]);
    if (value !== undefined && value !== "") {
      params[key] = value;
    }
  }

  const apiParams: Record<string, string> = {
    ...params,
    per_page: String(perPage),
  };
  const page = firstQuery(searchParams.page);
  if (page !== undefined && /^[1-9]\d*$/.test(page)) {
    apiParams.page = page;
  }

  return {
    params,
    apiQuery: `?${stableQueryString(apiParams)}`,
  };
}
