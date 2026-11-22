/**
 * Variantes de la page d'erreur (#47).
 *
 * Une graine stable (digest Next en production, message en développement)
 * choisit toujours la même variante : pas de tirage au sort, donc pas de
 * divergence d'hydratation entre serveur et client.
 */
export const ERROR_VARIANTS = ["sauce", "feu", "couverts"] as const;

export type ErrorVariant = (typeof ERROR_VARIANTS)[number];

export function pickErrorVariant(seed: string | undefined): ErrorVariant {
  if (!seed) {
    return ERROR_VARIANTS[0];
  }

  let hash = 0;
  for (let index = 0; index < seed.length; index += 1) {
    hash = (hash * 31 + seed.charCodeAt(index)) >>> 0;
  }

  return ERROR_VARIANTS[hash % ERROR_VARIANTS.length] ?? ERROR_VARIANTS[0];
}
