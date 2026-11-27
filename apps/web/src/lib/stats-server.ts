import {
  RestaurantStatsResponseSchema,
  type RestaurantStatsResponse,
} from "@nudf/shared-types";
import { getSessionJson } from "@/lib/auth-server";

export type StatsPeriod = "today" | "7d" | "30d";

/**
 * Lecture serveur des statistiques du restaurateur connecté (tickets #48, #64).
 *
 * Le cookie Sanctum est transmis par `getSessionJson` et le schéma Zod refuse
 * une réponse hors contrat. La période par défaut est celle du tableau de bord.
 */
export async function getMyStats(
  period: StatsPeriod = "7d",
): Promise<RestaurantStatsResponse> {
  return RestaurantStatsResponseSchema.parse(
    await getSessionJson("/api/v1/restaurant/dashboard/stats", { period }),
  );
}
