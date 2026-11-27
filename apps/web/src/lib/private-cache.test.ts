import { describe, expect, it, vi } from "vitest";
import { clearPrivateCaches, PRIVATE_CACHE_NAMES } from "./private-cache";

/**
 * Déconnexion (#74) : les caches Workbox qui peuvent contenir le profil ou
 * les commandes sont supprimés, sans faire échouer la déconnexion si le
 * navigateur refuse l'accès au stockage.
 */
describe("clearPrivateCaches", () => {
  it("supprime tous les caches Workbox connus", async () => {
    const deleted: string[] = [];
    const storage = {
      delete: vi.fn(async (name: string): Promise<boolean> => {
        deleted.push(name);

        return true;
      }),
    };

    await clearPrivateCaches(storage);

    expect(deleted).toEqual([...PRIVATE_CACHE_NAMES]);
  });

  it("ignore l'absence de Cache Storage", async () => {
    await expect(clearPrivateCaches(undefined)).resolves.toBeUndefined();
  });

  it("ignore un refus de suppression pour ne pas bloquer la déconnexion", async () => {
    const storage = {
      delete: vi.fn(async (): Promise<boolean> => {
        throw new Error("stockage refusé");
      }),
    };

    await expect(clearPrivateCaches(storage)).resolves.toBeUndefined();
  });
});
