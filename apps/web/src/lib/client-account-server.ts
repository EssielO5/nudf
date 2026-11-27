import {
  ClientOrderListResponseSchema,
  OrderResponseSchema,
  type ClientOrderListResponse,
  type Order,
} from "@nudf/shared-types";
import { getSessionJson, type SessionQuery } from "@/lib/auth-server";

/**
 * Lectures serveur du compte client (ticket #74).
 *
 * Le cookie de session est transmis à l'API ; aucune page ne lit l'historique
 * d'un autre compte. Une réponse hors contrat lève, comme les autres écrans
 * privés, plutôt que d'afficher une commande partielle.
 */
export async function getMyClientOrders(
  params?: SessionQuery,
): Promise<ClientOrderListResponse> {
  return ClientOrderListResponseSchema.parse(
    await getSessionJson("/api/v1/client/orders", params),
  );
}

export async function getMyClientOrder(reference: string): Promise<Order> {
  const parsed = OrderResponseSchema.parse(
    await getSessionJson(`/api/v1/client/orders/${encodeURIComponent(reference)}`),
  );

  return parsed.order;
}
