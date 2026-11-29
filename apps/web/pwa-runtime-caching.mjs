/**
 * Règles Workbox prioritaires du service worker (PWA).
 *
 * Le lien magique `/fr/r/{slug}` et `/en/r/{slug}` est un secret porteur :
 * le service worker ne doit jamais conserver l'écran restaurateur ni son
 * payload RSC, même en NetworkFirst (le cache HTTP `no-store` ne suffit pas à
 * Workbox). Cf. ADR-010 et ticket #41.
 *
 * Les réponses d'API et les écrans de session, de compte ou de commande
 * (tickets #59, #74 et #75) suivent la même règle : formulaires, profil,
 * historique, checkout, commandes et PII ne doivent jamais être resservis par
 * le cache du service worker. Les entrées déjà présentes sont purgées à la
 * connexion et à la déconnexion par `src/lib/pwa-caches.ts`.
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
    // Écrans de session, de compte, de commande et de back-office : ils
    // contiennent des formulaires, des cookies, des coordonnées ou des
    // commandes et ne sont jamais mis en cache.
    urlPattern:
      /^\w+:\/\/[^/]+\/(?:fr|en)\/(?:auth|restaurateur|compte|panier\/commande|commandes|paiement|admin)(?:\/|$)/,
    handler: "NetworkOnly",
  },
];
