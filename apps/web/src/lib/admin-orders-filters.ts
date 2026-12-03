/**
 * Recherche du filtre restaurant du back-office des commandes (#80).
 *
 * L'écran est rendu côté serveur : la saisie est un paramètre d'URL
 * (`restaurant_q`), relu et borné ici avant d'être transmis à l'API.
 */
export const RESTAURANT_SEARCH_MAX_LENGTH = 100;
export const RESTAURANT_OPTIONS_LIMIT = 100;

export function parseRestaurantSearch(
  value: string | undefined,
): string | undefined {
  if (value === undefined) {
    return undefined;
  }

  const trimmed = value.trim();

  return trimmed === "" || trimmed.length > RESTAURANT_SEARCH_MAX_LENGTH
    ? undefined
    : trimmed;
}

export function restaurantOptionsParams(
  search: string | undefined,
  selectedId: number | undefined,
): Record<string, string | number> {
  const params: Record<string, string | number> = {
    limit: RESTAURANT_OPTIONS_LIMIT,
  };

  if (search !== undefined) {
    params.q = search;
  }

  if (selectedId !== undefined) {
    params.restaurant_id = selectedId;
  }

  return params;
}
