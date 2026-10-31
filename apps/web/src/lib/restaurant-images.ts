/**
 * Photos de démonstration (Unsplash, licence Unsplash) en attendant les
 * vraies photos des restaurateurs. Provenance : `public/images/CREDITS.md`.
 * Le mapping est volontairement local au front : aucun changement d'API.
 */
const RESTAURANT_IMAGES: Record<string, string> = {
  "le-palais-beninois": "/images/restaurants/le-palais-beninois.jpg",
  "pasta-paradise": "/images/restaurants/pasta-paradise.jpg",
  "sushis-zen": "/images/restaurants/sushis-zen.jpg",
  "le-burger-cotonou": "/images/restaurants/le-burger-cotonou.jpg",
  "lart-culinaire": "/images/restaurants/lart-culinaire.jpg",
  "le-teranga": "/images/restaurants/le-teranga.jpg",
  "saveurs-dasie": "/images/restaurants/saveurs-dasie.jpg",
  "le-maquis-des-copains": "/images/restaurants/le-maquis-des-copains.jpg",
  "la-pizzeria-roma": "/images/restaurants/la-pizzeria-roma.jpg",
  "tacos-loco": "/images/restaurants/tacos-loco.jpg",
  "le-petit-baobab": "/images/restaurants/le-petit-baobab.jpg",
  "chez-maman-benin": "/images/restaurants/chez-maman-benin.jpg",
};

const FALLBACK_IMAGE = "/images/maquis-hero.jpg";

export function restaurantImage(slug: string): string {
  return RESTAURANT_IMAGES[slug] ?? FALLBACK_IMAGE;
}

export const RESTAURANT_IMAGE_CREDITS = [
  "Photos : Unsplash (licence Unsplash, usage libre, attribution appréciée).",
  "Voir apps/web/public/images/CREDITS.md pour les sources exactes.",
] as const;
