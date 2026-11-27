/**
 * Purge des caches Workbox qui peuvent contenir des données de session
 * (ticket #74).
 *
 * Le service worker ne met plus les réponses d'API et les écrans privés en
 * cache (règles NetworkOnly), mais les entrées écrites par une version
 * précédente restent sur l'appareil. La déconnexion les supprime avant de
 * forcer un rechargement complet, qui vide aussi le cache routeur de Next.
 */
export const PRIVATE_CACHE_NAMES = [
  "pages",
  "pages-rsc",
  "pages-rsc-prefetch",
  "apis",
  "cross-origin",
] as const;

export interface CacheStorageLike {
  delete(cacheName: string): Promise<boolean>;
}

export async function clearPrivateCaches(
  storage: CacheStorageLike | undefined = globalThis.caches,
): Promise<void> {
  if (storage === undefined) {
    return;
  }

  await Promise.all(
    PRIVATE_CACHE_NAMES.map((name) =>
      storage.delete(name).catch(() => false),
    ),
  );
}
