import type { OpeningHours } from "@nudf/shared-types";
import {
  RestaurantProfileResponseSchema,
  type RestaurantProfileResponse,
} from "@nudf/shared-types";
import { sessionWrite } from "@/lib/session-client";

/**
 * Écriture du profil restaurateur (ticket #61).
 *
 * La session et le CSRF viennent du client partagé. Le propriétaire, le slug,
 * le pays et le statut ne sont jamais envoyés : le serveur les décide.
 */

export interface ProfilePayload {
  name: string;
  description: string | null;
  phone: string;
  email: string | null;
  address: string;
  city: string;
  cuisine_type: string;
  price_range: string | null;
  opening_hours: OpeningHours;
}

export async function updateRestaurantProfile(
  payload: ProfilePayload,
): Promise<RestaurantProfileResponse> {
  return RestaurantProfileResponseSchema.parse(
    await sessionWrite("/api/v1/restaurant/profile", "PUT", { ...payload }),
  );
}
