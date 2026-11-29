import {
  SettlementListResponseSchema,
  type SettlementListResponse,
} from "@nudf/shared-types";
import { getSessionJson } from "@/lib/auth-server";

/**
 * Lectures serveur des reversements restaurant (ticket #84).
 */
export async function getSettlements(filters: {
  restaurantId?: number;
  page?: number;
  perPage?: number;
} = {}): Promise<SettlementListResponse> {
  return SettlementListResponseSchema.parse(
    await getSessionJson("/api/v1/admin/settlements", {
      restaurant_id: filters.restaurantId,
      page: filters.page,
      per_page: filters.perPage,
    }),
  );
}
