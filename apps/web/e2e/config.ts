/**
 * Configuration partagée des tests e2e.
 *
 * L'URL de l'API vient de l'environnement de l'application, avec la même
 * valeur de repli que le client web. Aucune spec ne doit figer l'URL locale :
 * une seule définition permet de faire tourner la suite contre un autre hôte.
 */
export const API_URL =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

/**
 * Origine publique servie par Playwright. Le build de production dérive ses
 * canonical de `NEXT_PUBLIC_SITE_URL` ; les deux restent alignés en local.
 */
export const WEB_URL =
  process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000";
