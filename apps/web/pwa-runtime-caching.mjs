/**
 * Règles Workbox prioritaires du service worker (PWA).
 *
 * Le lien magique `/fr/r/{slug}` et `/en/r/{slug}` est un secret porteur :
 * le service worker ne doit jamais conserver l'écran restaurateur ni son
 * payload RSC, même en NetworkFirst (le cache HTTP `no-store` ne suffit pas
 * à Workbox). Cf. ADR-010 et ticket #41.
 *
 * Ce tableau est extrait de `next.config.mjs` pour que le contrat soit
 * vérifié par `src/lib/pwa-runtime-caching.test.ts`.
 */
export const pwaRuntimeCaching = [
  {
    urlPattern: /^\w+:\/\/[^/]+\/(?:fr|en)\/r\//,
    handler: "NetworkOnly",
  },
  {
    // Écrans de session (ticket #59) : formulaires, cookies et jetons ne
    // doivent jamais être resservis par le service worker.
    urlPattern:
      /^\w+:\/\/[^/]+\/(?:fr|en)\/(?:auth|restaurateur)(?:\/|$)/,
    handler: "NetworkOnly",
  },
];
