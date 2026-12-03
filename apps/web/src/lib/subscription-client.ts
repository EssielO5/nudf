import {
  SubscriptionCheckoutResponseSchema,
  type SubscriptionCheckoutResponse,
} from "@nudf/shared-types";
import { sessionWrite } from "@/lib/session-client";

/**
 * Souscription d'une offre payante en mode démo (ADR-035).
 *
 * Le corps ne porte qu'un code de plan : le prix est relu par le serveur et
 * aucune donnée carte n'existe côté web.
 */
export async function subscribeToPlan(
  planCode: string,
): Promise<SubscriptionCheckoutResponse> {
  return SubscriptionCheckoutResponseSchema.parse(
    await sessionWrite("/api/v1/restaurant/subscription/checkout", "POST", {
      plan_code: planCode,
    }),
  );
}
