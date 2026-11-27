import {
  CategoryListResponseSchema,
  CategoryResponseSchema,
  DishResponseSchema,
  MenuCategoryOrderPayloadSchema,
  MenuCategoryPayloadSchema,
  MenuDishAvailabilityPayloadSchema,
  MenuDishPayloadSchema,
  OkResponseSchema,
  RestaurantMenuVerifyResponseSchema,
  type CategoryListResponse,
  type CategoryResponse,
  type DishResponse,
  type MenuCategoryOrderPayload,
  type MenuCategoryPayload,
  type MenuDishAvailabilityPayload,
  type MenuDishPayload,
  type RestaurantDish,
  type RestaurantMenuVerifyResponse,
} from "@nudf/shared-types";
import { sessionUpload, sessionWrite } from "@/lib/session-client";

/**
 * Écritures du menu restaurateur connecté (ticket #62).
 *
 * Toutes les charges utiles passent par les schémas Zod avant le réseau. La
 * session et le CSRF viennent du client partagé ; le schéma de réponse refuse
 * une API hors contrat.
 */

export async function createCategory(
  payload: MenuCategoryPayload,
): Promise<CategoryResponse> {
  return CategoryResponseSchema.parse(
    await sessionWrite(
      "/api/v1/restaurant/categories",
      "POST",
      MenuCategoryPayloadSchema.parse(payload),
    ),
  );
}

export async function updateCategory(
  id: number,
  payload: MenuCategoryPayload,
): Promise<CategoryResponse> {
  return CategoryResponseSchema.parse(
    await sessionWrite(
      `/api/v1/restaurant/categories/${id}`,
      "PUT",
      MenuCategoryPayloadSchema.parse(payload),
    ),
  );
}

export async function deleteCategory(id: number): Promise<void> {
  OkResponseSchema.parse(
    await sessionWrite(`/api/v1/restaurant/categories/${id}`, "DELETE", null),
  );
}

export async function reorderCategories(
  payload: MenuCategoryOrderPayload,
): Promise<CategoryListResponse> {
  return CategoryListResponseSchema.parse(
    await sessionWrite(
      "/api/v1/restaurant/categories/order",
      "PUT",
      MenuCategoryOrderPayloadSchema.parse(payload),
    ),
  );
}

export async function createDish(
  payload: MenuDishPayload,
): Promise<DishResponse> {
  return DishResponseSchema.parse(
    await sessionWrite(
      "/api/v1/restaurant/dishes",
      "POST",
      MenuDishPayloadSchema.parse(payload),
    ),
  );
}

export async function updateDish(
  id: number,
  payload: MenuDishPayload,
): Promise<DishResponse> {
  return DishResponseSchema.parse(
    await sessionWrite(
      `/api/v1/restaurant/dishes/${id}`,
      "PUT",
      MenuDishPayloadSchema.parse(payload),
    ),
  );
}

export async function deleteDish(id: number): Promise<void> {
  OkResponseSchema.parse(
    await sessionWrite(`/api/v1/restaurant/dishes/${id}`, "DELETE", null),
  );
}

export async function setDishAvailability(
  id: number,
  payload: MenuDishAvailabilityPayload,
): Promise<DishResponse> {
  return DishResponseSchema.parse(
    await sessionWrite(
      `/api/v1/restaurant/dishes/${id}/availability`,
      "PATCH",
      MenuDishAvailabilityPayloadSchema.parse(payload),
    ),
  );
}

export async function verifyMenu(): Promise<RestaurantMenuVerifyResponse> {
  return RestaurantMenuVerifyResponseSchema.parse(
    await sessionWrite("/api/v1/restaurant/menu/verify", "POST", null),
  );
}

/** Remplace la photo d'un plat (ticket #63). */
export async function uploadDishPhoto(
  id: number,
  file: File,
): Promise<RestaurantDish> {
  return DishResponseSchema.parse(
    await sessionUpload(`/api/v1/restaurant/dishes/${id}/image`, file),
  ).dish;
}

/** Supprime la photo d'un plat (ticket #63). */
export async function deleteDishPhoto(id: number): Promise<RestaurantDish> {
  return DishResponseSchema.parse(
    await sessionWrite(`/api/v1/restaurant/dishes/${id}/image`, "DELETE", null),
  ).dish;
}
