import {
  AdminRestaurantResponseSchema,
  RestaurantOnboardingResponseSchema,
  type AdminRestaurantResponse,
  type RestaurantOnboardingResponse,
} from "@nudf/shared-types";
import { sessionWrite } from "@/lib/session-client";

/**
 * Écritures d'onboarding et de validation admin (ticket #60).
 *
 * Toutes passent par la session Sanctum et le CSRF partagés. Le statut, le
 * propriétaire et le slug ne sont jamais envoyés : le serveur les décide.
 */

export interface OnboardingPayload {
  name: string;
  description?: string;
  phone: string;
  email?: string;
  address: string;
  city: string;
  cuisine_type: string;
  price_range?: string;
  lat?: number;
  lng?: number;
}

export async function submitRestaurantOnboarding(
  payload: OnboardingPayload,
): Promise<RestaurantOnboardingResponse> {
  return RestaurantOnboardingResponseSchema.parse(
    await sessionWrite("/api/v1/restaurant/onboarding", "POST", { ...payload }),
  );
}

export async function approveRestaurant(
  id: number,
): Promise<AdminRestaurantResponse> {
  return AdminRestaurantResponseSchema.parse(
    await sessionWrite(`/api/v1/admin/restaurants/${id}/approve`, "POST", null),
  );
}

export async function rejectRestaurant(
  id: number,
  reason: string,
): Promise<AdminRestaurantResponse> {
  return AdminRestaurantResponseSchema.parse(
    await sessionWrite(`/api/v1/admin/restaurants/${id}/reject`, "POST", {
      reason,
    }),
  );
}

export async function suspendRestaurant(
  id: number,
  reason: string,
): Promise<AdminRestaurantResponse> {
  return AdminRestaurantResponseSchema.parse(
    await sessionWrite(`/api/v1/admin/restaurants/${id}/suspend`, "POST", {
      reason,
    }),
  );
}
