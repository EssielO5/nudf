import {
  AdminRestaurantListResponseSchema,
  RestaurantOnboardingStateSchema,
  type AdminRestaurantListResponse,
  type RestaurantOnboarding,
} from "@nudf/shared-types";
import { getSessionJson } from "@/lib/auth-server";

/**
 * Lectures serveur de l'onboarding et du back-office (ticket #60).
 *
 * La session est portée par le cookie Sanctum ; les schémas Zod valident la
 * réponse API avant tout rendu.
 */

/** Fiche du restaurateur connecté, ou `null` s'il n'en a pas encore soumis. */
export async function getMyOnboarding(): Promise<RestaurantOnboarding | null> {
  const data = RestaurantOnboardingStateSchema.parse(
    await getSessionJson("/api/v1/restaurant/onboarding"),
  );

  return data.restaurant;
}

/** Liste admin des restaurants, demandes en attente d'abord. */
export async function getAdminRestaurants(): Promise<AdminRestaurantListResponse> {
  const perPage = 100;
  const maxPages = 10;
  const first = AdminRestaurantListResponseSchema.parse(
    await getSessionJson("/api/v1/admin/restaurants", {
      per_page: perPage,
      page: 1,
    }),
  );

  const data = [...first.data];
  const lastPage = Math.min(first.meta.last_page, maxPages);

  for (let page = 2; page <= lastPage; page += 1) {
    const next = AdminRestaurantListResponseSchema.parse(
      await getSessionJson("/api/v1/admin/restaurants", {
        per_page: perPage,
        page,
      }),
    );
    data.push(...next.data);
  }

  return {
    data,
    meta: first.meta,
  };
}
