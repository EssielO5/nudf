import createNextIntlPlugin from "next-intl/plugin";
import withPwaInit from "@ducanh2912/next-pwa";
import { pwaRuntimeCaching } from "./pwa-runtime-caching.mjs";

const withPwa = withPwaInit({
  dest: "public",
  // Pas de pré-chauffage du cache `pages` après chaque navigation : le script
  // swe-worker refetchait la page ouverte et doublait les vues comptées
  // (ADR-013). Le runtime `pages` en NetworkFirst cache déjà les visites.
  cacheOnFrontEndNav: false,
  reloadOnOnline: true,
  // Pas de service worker en développement : il interceptait les navigations
  // et servait du cache, ce qui désactivait les gestionnaires React après
  // navigation interne (tracking /click perdu, #39). En production le SW
  // reste actif comme avant.
  disable: process.env.NODE_ENV === "development",
  // Les règles ci-dessous passent avant les règles par défaut (pages, RSC).
  extendDefaultRuntimeCaching: true,
  workboxOptions: {
    disableDevLogs: true,
    // Lien magique hors cache : règle vérifiée par
    // `src/lib/pwa-runtime-caching.test.ts`.
    runtimeCaching: pwaRuntimeCaching,
  },
});

const withNextIntl = createNextIntlPlugin("./src/i18n/request.ts");

/** @type {import('next').NextConfig} */
const nextConfig = {
  reactStrictMode: true,
  // #53 : ne pas publier la pile Next dans X-Powered-By.
  poweredByHeader: false,
  // La normalisation des barres obliques finales doit porter les en-têtes de
  // sécurité, dont `no-store` et `no-referrer` du lien magique. Next la ferait
  // avant le middleware, sans en-têtes : elle est normalisée par rewrite dans
  // `src/middleware.ts` (revue #53).
  skipTrailingSlashRedirect: true,
  /**
   * Métadonnées SEO dans <head> pour tous les clients (#46). Next 15.5 streame
   * les métadonnées des pages dynamiques en fin de <body> hors UA de bots
   * connus ; Lighthouse 13 (UA HeadlessChrome) et plusieurs crawlers ne lisent
   * alors ni description ni canonical. Le coût reste borné : generateMetadata
   * et la page partagent le même cache API (liste et fiche).
   */
  htmlLimitedBots: /.*/,
  images: {
    // Évite les candidats 3840px inutiles (et le 400 du service worker) :
    // les photos sources font 1200-1800 px de large.
    deviceSizes: [390, 640, 768, 1024, 1280, 1440, 1600],
  },
  /**
   * Écran restaurateur (#34) : le lien magique est un secret porteur. La page
   * n'est ni mise en cache, ni indexée (ADR-010, US 27 et 40). Le
   * `Referrer-Policy: no-referrer` est posé par `src/middleware.ts` sur le
   * chemin canonique ; la variante à barre oblique finale y est normalisée
   * par rewrite et garde le même référent (#53).
   */
  async headers() {
    return [
      {
        source: "/:locale(fr|en)/r/:slug",
        headers: [
          { key: "Cache-Control", value: "no-store, max-age=0" },
          { key: "X-Robots-Tag", value: "noindex, nofollow" },
        ],
      },
      {
        // Auth et compte (ticket #59) : jamais de cache, jamais d'indexation.
        source: "/:locale(fr|en)/auth/:path*",
        headers: [
          { key: "Cache-Control", value: "no-store, max-age=0" },
          { key: "X-Robots-Tag", value: "noindex, nofollow" },
        ],
      },
      {
        source: "/:locale(fr|en)/restaurateur",
        headers: [
          { key: "Cache-Control", value: "no-store, max-age=0" },
          { key: "X-Robots-Tag", value: "noindex, nofollow" },
        ],
      },
    ];
  },
};

export default withNextIntl(withPwa(nextConfig));
