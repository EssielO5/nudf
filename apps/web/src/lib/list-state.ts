import { readPerPage } from "@/lib/pagination";
import { firstQuery } from "@/lib/search-params";
import { stableQueryString } from "@/lib/seo";

/**
 * État d'une page de liste : params rejoués dans les liens, taille de page
 * effective et requête API. Partagé par la page et `generateMetadata` pour
 * que le canonical, la pagination et la requête restent identiques.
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
  perPage: number;
  /** Paramètres utiles de l'URL, bornés et sans clé inconnue. */
  params: Record<string, string>;
  /** Requête API `?…` déterministe (taille de page effective incluse). */
  apiQuery: string;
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
    perPage,
    params,
    apiQuery: `?${stableQueryString(apiParams)}`,
  };
}
