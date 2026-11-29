import {
  AdminPlanListResponseSchema,
  type AdminPlanListResponse,
} from "@nudf/shared-types";
import { getSessionJson } from "@/lib/auth-server";

/**
 * Catalogue des plans lu par l'admin (ticket #85).
 *
 * La session Sanctum est portée par le cookie ; le schéma Zod garantit que
 * l'écran ne reçoit ni prix inventé ni donnée de paiement.
 */
export async function getAdminPlans(): Promise<AdminPlanListResponse> {
  return AdminPlanListResponseSchema.parse(
    await getSessionJson("/api/v1/admin/plans"),
  );
}
