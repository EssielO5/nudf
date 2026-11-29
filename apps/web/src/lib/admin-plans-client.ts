import {
  AssignRestaurantPlanPayloadSchema,
  RestaurantSubscriptionResponseSchema,
  type RestaurantSubscription,
} from "@nudf/shared-types";
import { sessionWrite } from "@/lib/session-client";

/**
 * Assignation d'un plan par l'admin (ticket #85, ADR-033).
 *
 * Seul le code du plan est envoyé : le prix, la devise et le nom restent en
 * base. Une réponse hors contrat est refusée avant tout rendu.
 */
export async function assignRestaurantPlan(
  restaurantId: number,
  plan: string,
): Promise<RestaurantSubscription> {
  const payload = AssignRestaurantPlanPayloadSchema.parse({ plan });

  return RestaurantSubscriptionResponseSchema.parse(
    await sessionWrite(
      `/api/v1/admin/restaurants/${restaurantId}/plan`,
      "POST",
      payload,
    ),
  ).subscription;
}
