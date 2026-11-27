/**
 * Règles Workbox prioritaires du service worker (PWA).
 *
 * Le lien magique `/fr/r/{slug}` et `/en/r/{slug}` est un secret porteur :
 * le service worker ne doit jamais conserver l'écran restaurateur ni son
 * payload RSC, même en NetworkFirst (le cache HTTP `no-store` ne suffit pas à
 * Workbox). Cf. ADR-010 et ticket #41.
 *
 * Les réponses d'API et les écrans de session ou de commande (tickets #59 et
 * #74) suivent la même règle : profil, historique, checkout et commandes
 * portent des données personnelles et ne doivent jamais être resservis par le
 * cache du service worker.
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
    // Toute réponse d'API, publique ou privée : une réponse authentifiée ne
    // doit jamais survivre à la session, même si l'API envoie no-store.
    urlPattern: /^\w+:\/\/[^/]+\/api\//,
    handler: "NetworkOnly",
  },
  {
    // Écrans de session, de compte et de commande : formulaires, profil,
    // historique, checkout et coordonnées ne sont jamais mis en cache.
    urlPattern:
      /^\w+:\/\/[^/]+\/(?:fr|en)\/(?:auth|restaurateur|compte|panier\/commande|commandes|admin)(?:\/|$)/,
    handler: "NetworkOnly",
  },
];
