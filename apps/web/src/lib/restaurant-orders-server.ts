import {
  RestaurantOrderListResponseSchema,
  type RestaurantOrderListResponse,
} from "@nudf/shared-types";
import { getSessionJson } from "@/lib/auth-server";

/**
 * Lecture serveur des commandes du restaurant connecté (ticket #73).
 *
 * Le cookie Sanctum est transmis par `getSessionJson` ; le schéma Zod refuse
 * une réponse hors contrat. Le serveur reste seul juge du périmètre : ces
 * fonctions ne transmettent aucun identifiant de restaurant.
 */
export interface RestaurantOrderFilters {
  status?: string;
  page?: number;
  per_page?: number;
}

export async function getMyOrders(
  filters: RestaurantOrderFilters = {},
): Promise<RestaurantOrderListResponse> {
  return RestaurantOrderListResponseSchema.parse(
    await getSessionJson("/api/v1/restaurant/orders", {
      status: filters.status,
      page: filters.page,
      per_page: filters.per_page,
    }),
  );
}
