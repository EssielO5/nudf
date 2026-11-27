import {
  AdminOrderResponseSchema,
  type AdminOrder,
} from "@nudf/shared-types";
import { sessionWrite } from "@/lib/session-client";

/**
 * Révélation explicite des coordonnées client (ticket #75).
 *
 * Le POST ne modifie jamais la commande : il rend les champs masqués et laisse
 * une trace d'audit côté API. Le SCREEN confirme ensuite que l'action est
 * journalisée.
 */
export async function revealAdminOrderPersonalData(
  id: number,
): Promise<AdminOrder> {
  return AdminOrderResponseSchema.parse(
    await sessionWrite(`/api/v1/admin/orders/${id}/reveal`, "POST", null),
  ).order;
}
