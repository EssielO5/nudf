/**
 * En-têtes des écrans privés (tickets #59 et #74).
 *
 * Ces pages portent une session, des coordonnées ou des commandes. Elles ne
 * doivent jamais être stockées par un cache HTTP, un proxy ou un CDN, ni
 * indexées. Les sources vivent ici pour être vérifiées par
 * `src/lib/private-page-headers.test.ts` et consommées par `next.config.mjs`.
 */
export const PRIVATE_PAGE_HEADERS = [
  { key: "Cache-Control", value: "no-store, max-age=0" },
  { key: "X-Robots-Tag", value: "noindex, nofollow" },
];

export const PRIVATE_PAGE_SOURCES = [
  "/:locale(fr|en)/auth/:path*",
  "/:locale(fr|en)/restaurateur/:path*",
  "/:locale(fr|en)/compte/:path*",
  "/:locale(fr|en)/panier/commande",
  "/:locale(fr|en)/commandes/:path*",
  "/:locale(fr|en)/paiement/:path*",
  "/:locale(fr|en)/admin/:path*",
];

export const privatePageHeaderRules = PRIVATE_PAGE_SOURCES.map((source) => ({
  source,
  headers: PRIVATE_PAGE_HEADERS,
}));
