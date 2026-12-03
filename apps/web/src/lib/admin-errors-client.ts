import {
  AdminErrorEventResponseSchema,
  type AdminErrorEvent,
} from "@nudf/shared-types";
import { sessionWrite } from "@/lib/session-client";

/**
 * Révélation explicite du contexte de requête et de la trace (ticket #58).
 *
 * Le POST ne modifie rien : il rend les champs masqués et laisse une trace
 * d'audit côté API, écrite avant la réponse.
 */
export async function revealAdminError(id: number): Promise<AdminErrorEvent> {
  return AdminErrorEventResponseSchema.parse(
    await sessionWrite(`/api/v1/admin/errors/${id}/reveal`, "POST", null),
  ).error_event;
}
