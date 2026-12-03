import { PublicConfigSchema } from "@nudf/shared-types";
import { API_URL } from "@/lib/api-url";

/**
 * Configuration publique de l'API (mode démo, ADR-035).
 *
 * Le web apprend le mode démo par le contrat `GET /api/v1/config`, jamais par
 * une variable d'environnement : aucun secret ni nom de prestataire n'est lu.
 * En cas de doute (API injoignable, réponse hors contrat), le mode démo est
 * considéré inactif : le bandeau ne s'affiche que sur une preuve explicite.
 */

/** Interprète une réponse brute ; tout ce qui sort du contrat vaut `false`. */
export function parseDemoMode(data: unknown): boolean {
  const parsed = PublicConfigSchema.safeParse(data);

  return parsed.success && parsed.data.payment.demo_mode;
}

export async function isDemoMode(): Promise<boolean> {
  try {
    const response = await fetch(new URL("/api/v1/config", API_URL), {
      headers: { Accept: "application/json" },
      // Lecture légère, mise en cache courte : un seul appel par fenêtre
      // plutôt qu'un par page vue, pour ne pas peser sur le quota public.
      next: { revalidate: 30 },
      signal: AbortSignal.timeout(2000),
    });

    if (!response.ok) {
      return false;
    }

    return parseDemoMode(await response.json());
  } catch {
    return false;
  }
}
