import {
  RestaurantPlansResponseSchema,
  type RestaurantPlansResponse,
} from "@nudf/shared-types";
import { getSessionJson } from "@/lib/auth-server";

/**
 * Offres actives proposées au restaurateur connecté (ADR-035). Les prix
 * viennent de l'API ; le schéma Zod refuse une réponse hors contrat.
 */
export async function getMyPlans(): Promise<RestaurantPlansResponse> {
  return RestaurantPlansResponseSchema.parse(
    await getSessionJson("/api/v1/restaurant/plans"),
  );
}
