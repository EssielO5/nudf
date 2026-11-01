export const DEFAULT_PER_PAGE = 12;
export const MAX_PER_PAGE = 24;

/**
 * Taille de page de la liste web : borne 1..24, 12 par défaut (issue #20).
 * Le contrat API reste libre (1..100) ; c'est une règle d'affichage.
 */
export function readPerPage(value: string | null | undefined): number {
  if (value === undefined || value === null || value === "") {
    return DEFAULT_PER_PAGE;
  }

  const parsed = Number(value);
  if (!Number.isInteger(parsed)) {
    return DEFAULT_PER_PAGE;
  }

  return Math.min(Math.max(parsed, 1), MAX_PER_PAGE);
}
