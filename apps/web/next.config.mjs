import createNextIntlPlugin from "next-intl/plugin";
import withPwaInit from "@ducanh2912/next-pwa";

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
    runtimeCaching: [
      {
        // Le lien magique est un secret porteur : le service worker ne doit
        // jamais conserver l'écran restaurateur ni son payload RSC, même en
        // NetworkFirst (le cache HTTP no-store ne suffit pas à Workbox).
        urlPattern: /^\w+:\/\/[^/]+\/(?:fr|en)\/r\//,
        handler: "NetworkOnly",
      },
    ],
  },
});

const withNextIntl = createNextIntlPlugin("./src/i18n/request.ts");

/** @type {import('next').NextConfig} */
const nextConfig = {
  reactStrictMode: true,
  images: {
    // Évite les candidats 3840px inutiles (et le 400 du service worker) :
    // les photos sources font 1200-1800 px de large.
    deviceSizes: [390, 640, 768, 1024, 1280, 1440, 1600],
  },
  /**
   * Écran restaurateur (#34) : le lien magique est un secret porteur. La page
   * n'est ni mise en cache, ni indexée, et ne transmet jamais l'URL signée en
   * referrer (ADR-010, US 27 et 40).
   */
  async headers() {
    return [
      {
        source: "/:locale(fr|en)/r/:slug",
        headers: [
          { key: "Cache-Control", value: "no-store, max-age=0" },
          { key: "Referrer-Policy", value: "no-referrer" },
          { key: "X-Robots-Tag", value: "noindex, nofollow" },
        ],
      },
    ];
  },
};

export default withNextIntl(withPwa(nextConfig));
