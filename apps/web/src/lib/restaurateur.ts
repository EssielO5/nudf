import {
  RestaurateurScreenResponseSchema,
  type RestaurateurScreenResponse,
} from "@nudf/shared-types";
import { apiGet } from "@/lib/api-client";

/** Paramètres de signature portés par le lien magique web (ADR-010). */
export interface MagicLinkCredentials {
  expires: string;
  signature: string;
}

/**
 * Lecture signée de l'écran restaurateur (#34).
 *
 * La page web transmet telle quelle l'expiration et la signature du lien reçu
 * à `GET /api/v1/r/{slug}` (ticket #33). Cette route ne touche jamais
 * `views_count` : la visite du Restaurateur n'est pas une visite de la fiche
 * publique (ADR-013).
 */
export async function getRestaurateurScreen(
  slug: string,
  link: MagicLinkCredentials,
): Promise<RestaurateurScreenResponse> {
  return RestaurateurScreenResponseSchema.parse(
    await apiGet(`/r/${encodeURIComponent(slug)}`, {
      expires: link.expires,
      signature: link.signature,
    }),
  );
}
