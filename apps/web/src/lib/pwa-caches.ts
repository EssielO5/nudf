/**
 * Caches runtime du service worker qui peuvent contenir des écrans de
 * session (tickets #59, #74 et #75).
 *
 * Les règles `NetworkOnly` empêchent les nouvelles visites d'entrer dans ces
 * caches, mais des entrées déjà présentes survivent jusqu'à leur expiration
 * (24 h pour `pages`/`pages-rsc`). On les supprime donc à la connexion et à la
 * déconnexion, pour qu'un profil de navigateur partagé ne conserve pas les
 * commandes ou le profil d'un utilisateur précédent.
 */
export const PRIVATE_SERVICE_WORKER_CACHES = [
  "pages",
  "pages-rsc",
  "pages-rsc-prefetch",
  "apis",
  "cross-origin",
] as const;

/**
 * Supprime les caches privés, sans jamais faire échouer l'authentification :
 * un navigateur sans CacheStorage ou un cache verrouillé reste un cas normal.
 */
export async function clearPrivateServiceWorkerCaches(): Promise<void> {
  if (typeof caches === "undefined") {
    return;
  }

  try {
    await Promise.all(
      PRIVATE_SERVICE_WORKER_CACHES.map((name) =>
        caches.delete(name).catch(() => false),
      ),
    );
  } catch {
    // Nettoyage best-effort : le service worker ne doit pas bloquer la
    // connexion ou la déconnexion.
  }
}
