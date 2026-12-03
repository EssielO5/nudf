import {
  AdminOrderListResponseSchema,
  AdminOrderResponseWithPaymentsSchema,
  AdminOrderRestaurantOptionsResponseSchema,
  type AdminOrderListResponse,
  type AdminOrderRestaurantOption,
  type AdminOrderWithPayments,
  type OrderStatus,
} from "@nudf/shared-types";
import { restaurantOptionsParams } from "@/lib/admin-orders-filters";
import { getSessionJson } from "@/lib/auth-server";

/**
 * Lectures serveur du back-office admin des commandes (ticket #75).
 *
 * Le cookie Sanctum est transmis par `getSessionJson` et le schéma Zod refuse
 * une réponse hors contrat. Ces fonctions ne changent jamais le statut d'une
 * commande : le back-office est en lecture seule.
 */
export interface AdminOrderFilters {
  status?: OrderStatus;
  restaurantId?: number;
  from?: string;
  to?: string;
  page?: number;
  perPage?: number;
}

export async function getAdminOrders(
  filters: AdminOrderFilters = {},
): Promise<AdminOrderListResponse> {
  return AdminOrderListResponseSchema.parse(
    await getSessionJson("/api/v1/admin/orders", {
      status: filters.status,
      restaurant_id: filters.restaurantId,
      from: filters.from,
      to: filters.to,
      page: filters.page,
      per_page: filters.perPage,
    }),
  );
}

export async function getAdminOrder(id: number): Promise<AdminOrderWithPayments> {
  return AdminOrderResponseWithPaymentsSchema.parse(
    await getSessionJson(`/api/v1/admin/orders/${id}`),
  ).order;
}

/**
 * Options du filtre restaurant, fiches supprimées comprises. La réponse ne
 * contient que `id` et `name` : aucun contact n'est chargé pour un filtre.
 * La liste est bornée ; la recherche `q` la restreint par nom et la fiche
 * sélectionnée (`restaurant_id`) reste toujours proposée (#80).
 */
export async function getAdminRestaurantOptions(
  search?: string,
  selectedId?: number,
): Promise<AdminOrderRestaurantOption[]> {
  return AdminOrderRestaurantOptionsResponseSchema.parse(
    await getSessionJson(
      "/api/v1/admin/orders/restaurants",
      restaurantOptionsParams(search, selectedId),
    ),
  ).data;
}
