import { expect } from "@playwright/test";
import type { APIRequestContext } from "@playwright/test";

/** Variantes d'une route dynamique : rendu HTML, puis payload RSC. */
const RENDER_VARIANTS: Record<string, string>[] = [{}, { RSC: "1" }];

/**
 * Contrat de fraîcheur (ADR-013, ADR-015) : une route dynamique (fiche, liste)
 * ne doit jamais être stockable par un cache de route, ni en HTML ni en
 * payload RSC. Next 15 a changé ses défauts, le contrat ne bouge pas.
 */
export async function expectNotStorable(
  request: APIRequestContext,
  path: string,
): Promise<void> {
  for (const headers of RENDER_VARIANTS) {
    const response = await request.get(path, { headers });
    expect(response.status()).toBe(200);
    expect(response.headers()["cache-control"]).toContain("no-store");
  }
}
