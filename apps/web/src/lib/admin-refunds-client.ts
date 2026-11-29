import {
  AdminRefundResponseSchema,
  type AdminRefund,
  type ProcessRefundPayload,
  type StoreRefundPayload,
} from "@nudf/shared-types";
import { sessionWrite } from "@/lib/session-client";

/**
 * Remboursements admin (ticket #84, ADR-019).
 *
 * La demande porte une clé d'idempotence générée par l'écran : un double clic
 * ou un rejeu réseau renvoie la même demande. La clôture manuelle est une
 * action séparée, elle aussi auditée côté API.
 */
export async function requestRefund(
  paymentId: number,
  payload: StoreRefundPayload,
): Promise<AdminRefund> {
  return AdminRefundResponseSchema.parse(
    await sessionWrite(
      `/api/v1/admin/payments/${paymentId}/refunds`,
      "POST",
      payload,
    ),
  ).refund;
}

export async function processRefund(
  refundId: number,
  payload: ProcessRefundPayload,
): Promise<AdminRefund> {
  return AdminRefundResponseSchema.parse(
    await sessionWrite(
      `/api/v1/admin/refunds/${refundId}`,
      "PATCH",
      payload,
    ),
  ).refund;
}
