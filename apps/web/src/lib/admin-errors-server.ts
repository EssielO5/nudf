import {
  AdminErrorEventListResponseSchema,
  AdminErrorEventResponseSchema,
  type AdminErrorEvent,
  type AdminErrorEventListResponse,
  type ErrorLevel,
} from "@nudf/shared-types";
import { getSessionJson } from "@/lib/auth-server";

/**
 * Lectures serveur du journal d'erreurs admin (ticket #58).
 *
 * Le cookie Sanctum est transmis par `getSessionJson` et le schéma Zod refuse
 * une réponse hors contrat, notamment un détail non révélé qui porterait
 * `request` ou `trace`. Lecture seule : aucune écriture ici.
 */
export interface AdminErrorFilters {
  level?: ErrorLevel;
  type?: string;
  q?: string;
  from?: string;
  to?: string;
  page?: number;
  perPage?: number;
}

export async function getAdminErrors(
  filters: AdminErrorFilters = {},
): Promise<AdminErrorEventListResponse> {
  return AdminErrorEventListResponseSchema.parse(
    await getSessionJson("/api/v1/admin/errors", {
      level: filters.level,
      type: filters.type,
      q: filters.q,
      from: filters.from,
      to: filters.to,
      page: filters.page,
      per_page: filters.perPage,
    }),
  );
}

export async function getAdminError(id: number): Promise<AdminErrorEvent> {
  return AdminErrorEventResponseSchema.parse(
    await getSessionJson(`/api/v1/admin/errors/${id}`),
  ).error_event;
}
