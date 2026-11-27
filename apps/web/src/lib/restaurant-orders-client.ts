import {
  RestaurantOrderResponseSchema,
  TransitionOrderPayloadSchema,
  type RestaurantOrder,
  type TransitionOrderPayload,
} from "@nudf/shared-types";
import { sessionWrite } from "@/lib/session-client";

/**
 * Actions du restaurateur sur une commande (ticket #73).
 *
 * Toutes passent par la session Sanctum et le CSRF partagé. Le serveur valide
 * la transition et le périmètre du restaurant ; ces fonctions ne font que
 * transporter l'intention et valider la réponse.
 */

async function action(
  id: number,
  suffix: string,
  body: Record<string, unknown> | null,
): Promise<RestaurantOrder> {
  return RestaurantOrderResponseSchema.parse(
    await sessionWrite(
      `/api/v1/restaurant/orders/${id}/${suffix}`,
      "POST",
      body,
    ),
  ).order;
}

export function acceptRestaurantOrder(id: number): Promise<RestaurantOrder> {
  return action(id, "accept", null);
}

export function rejectRestaurantOrder(
  id: number,
  reason: string,
): Promise<RestaurantOrder> {
  return action(id, "reject", { reason });
}

export function cancelRestaurantOrder(
  id: number,
  reason: string,
): Promise<RestaurantOrder> {
  return action(id, "cancel", { reason });
}

export function transitionRestaurantOrder(
  id: number,
  status: TransitionOrderPayload["status"],
): Promise<RestaurantOrder> {
  const payload = TransitionOrderPayloadSchema.parse({ status });

  return action(id, "transition", payload);
}
