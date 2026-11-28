import { afterEach, describe, expect, it, vi } from "vitest";
import {
  clearPrivateServiceWorkerCaches,
  PRIVATE_SERVICE_WORKER_CACHES,
} from "./pwa-caches";

/**
 * Nettoyage des caches PWA privés (tickets #59 et #75).
 *
 * Les écrans de session ne doivent pas survivre à une connexion ou une
 * déconnexion, même si une ancienne entrée a été créée avant la règle
 * `NetworkOnly`. Le test vérifie chaque nom et le cas sans CacheStorage.
 */
describe("caches PWA privés", () => {
  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("supprime chaque cache privé connu", async () => {
    const remove = vi.fn().mockResolvedValue(true);
    vi.stubGlobal("caches", { delete: remove });

    await clearPrivateServiceWorkerCaches();

    expect(remove).toHaveBeenCalledTimes(PRIVATE_SERVICE_WORKER_CACHES.length);

    for (const name of PRIVATE_SERVICE_WORKER_CACHES) {
      expect(remove).toHaveBeenCalledWith(name);
    }
  });

  it("inclut les réponses d'API dans les caches purgés", () => {
    expect(PRIVATE_SERVICE_WORKER_CACHES).toContain("apis");
  });

  it("ne fait rien quand CacheStorage est absent", async () => {
    vi.stubGlobal("caches", undefined);

    await expect(clearPrivateServiceWorkerCaches()).resolves.toBeUndefined();
  });

  it("ignore un cache verrouillé sans faire échouer la session", async () => {
    vi.stubGlobal("caches", {
      delete: vi.fn().mockRejectedValue(new Error("cache verrouillé")),
    });

    await expect(clearPrivateServiceWorkerCaches()).resolves.toBeUndefined();
  });
});
