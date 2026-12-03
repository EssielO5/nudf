import {
  OpeningHoursPayloadSchema,
  RestaurantProfileResponseSchema,
  type OpeningHoursPayload,
  type RestaurantProfile,
  type RestaurantProfileResponse,
} from "@nudf/shared-types";
import { sessionUpload, sessionWrite } from "@/lib/session-client";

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
  delivery_fee: number;
  /** Position du restaurant (#67) : les deux ensemble, ou deux null pour la retirer. */
  lat: number | null;
  lng: number | null;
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

export type RestaurantPhotoKind = "cover" | "logo";

/** Remplace la couverture ou le logo (ticket #63). */
export async function uploadRestaurantPhoto(
  kind: RestaurantPhotoKind,
  file: File,
): Promise<RestaurantProfile> {
  return RestaurantProfileResponseSchema.parse(
    await sessionUpload(`/api/v1/restaurant/profile/${kind}`, file),
  ).restaurant;
}

/** Supprime la couverture ou le logo (ticket #63). */
export async function deleteRestaurantPhoto(
  kind: RestaurantPhotoKind,
): Promise<RestaurantProfile> {
  return RestaurantProfileResponseSchema.parse(
    await sessionWrite(`/api/v1/restaurant/profile/${kind}`, "DELETE", null),
  ).restaurant;
}
