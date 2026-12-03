import { z } from "zod";

/**
 * Configuration publique de l'API (mode démo, ADR-035).
 *
 * Un seul drapeau : le web affiche le bandeau « paiement simulé » sans jamais
 * connaître le prestataire ni un secret. Schéma strict : toute clé inattendue
 * est refusée.
 */
export const PublicConfigSchema = z
  .object({
    payment: z.object({ demo_mode: z.boolean() }).strict(),
  })
  .strict();
export type PublicConfig = z.infer<typeof PublicConfigSchema>;
