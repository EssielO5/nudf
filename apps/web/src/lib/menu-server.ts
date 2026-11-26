import {
  RestaurantMenuResponseSchema,
  type RestaurantMenuResponse,
} from "@nudf/shared-types";
import { getSessionJson } from "@/lib/auth-server";

/**
 * Lecture serveur du menu privé du restaurateur (ticket #62).
 *
 * Le cookie Sanctum est transmis par `getSessionJson` ; le schéma Zod refuse
 * une réponse hors contrat avant tout rendu.
 */
export async function getMyMenu(): Promise<RestaurantMenuResponse> {
  return RestaurantMenuResponseSchema.parse(
    await getSessionJson("/api/v1/restaurant/menu"),
  );
}
