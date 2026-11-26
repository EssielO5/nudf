import {
  RestaurantProfileResponseSchema,
  type RestaurantProfile,
} from "@nudf/shared-types";
import { getSessionJson } from "@/lib/auth-server";

/**
 * Lecture serveur de la fiche privée du restaurateur (ticket #61).
 *
 * Le cookie Sanctum est transmis par `getSessionJson` ; le schéma Zod refuse
 * une réponse hors contrat avant tout rendu.
 */
export async function getMyProfile(): Promise<RestaurantProfile> {
  return RestaurantProfileResponseSchema.parse(
    await getSessionJson("/api/v1/restaurant/profile"),
  ).restaurant;
}
