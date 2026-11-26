import {
  OpeningHoursPayloadSchema,
  RestaurantProfileResponseSchema,
  type OpeningHoursPayload,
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
  opening_hours: OpeningHoursPayload;
}

export async function updateRestaurantProfile(
  payload: ProfilePayload,
): Promise<RestaurantProfileResponse> {
  // Double barrière : le formulaire valide déjà, et l'écriture refuse une
  // charge utile hors contrat avant de toucher le réseau (ADR-004 §4).
  const openingHours = OpeningHoursPayloadSchema.parse(payload.opening_hours);

  return RestaurantProfileResponseSchema.parse(
    await sessionWrite("/api/v1/restaurant/profile", "PUT", {
      ...payload,
      opening_hours: openingHours,
    }),
  );
}
