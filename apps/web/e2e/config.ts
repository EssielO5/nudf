/**
 * Configuration partagée des tests e2e.
 *
 * L'URL de l'API vient de l'environnement de l'application, avec la même
 * valeur de repli que le client web. Aucune spec ne doit figer l'URL locale :
 * une seule définition permet de faire tourner la suite contre un autre hôte.
 */
export const API_URL =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

/** URL publique du site, même repli que `NEXT_PUBLIC_SITE_URL` côté Next. */
export const SITE_URL =
  process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000";
