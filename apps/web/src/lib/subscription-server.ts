import {
  RestaurantSubscriptionResponseSchema,
  type RestaurantSubscription,
} from "@nudf/shared-types";
import { getSessionJson } from "@/lib/auth-server";

/**
 * Plan et statut d'abonnement du restaurateur connecté (ticket #85).
 *
 * Lecture seule : aucune mutation n'est exposée côté web. Le schéma Zod
 * refuse une réponse hors contrat, y compris une donnée de paiement.
 */
export async function getMySubscription(): Promise<RestaurantSubscription> {
  return RestaurantSubscriptionResponseSchema.parse(
    await getSessionJson("/api/v1/restaurant/subscription"),
  ).subscription;
}
