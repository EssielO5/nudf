import {
  AdminOrderResponseWithPaymentsSchema,
  type AdminOrderWithPayments,
} from "@nudf/shared-types";
import { sessionRead, sessionWrite } from "@/lib/session-client";

/**
 * Révélation explicite des coordonnées client (ticket #75).
 *
 * Le POST ne modifie jamais la commande : il rend les champs masqués et laisse
 * une trace d'audit côté API. Le SCREEN confirme ensuite que l'action est
 * journalisée.
 */
export async function revealAdminOrderPersonalData(
  id: number,
): Promise<AdminOrderWithPayments> {
  return AdminOrderResponseWithPaymentsSchema.parse(
    await sessionWrite(`/api/v1/admin/orders/${id}/reveal`, "POST", null),
  ).order;
}

/**
 * Relecture du détail après une action de remboursement (ticket #84).
 *
 * Le serveur reste la source de vérité du montant remboursable et du statut du
 * paiement : l'écran ne les recalcule pas.
 */
export async function refreshAdminOrder(
  id: number,
): Promise<AdminOrderWithPayments> {
  return AdminOrderResponseWithPaymentsSchema.parse(
    await sessionRead(`/api/v1/admin/orders/${id}`),
  ).order;
}
