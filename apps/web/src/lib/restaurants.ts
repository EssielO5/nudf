import { cache } from "react";
import {
  MenuResponseSchema,
  RestaurantDetailResponseSchema,
} from "@nudf/shared-types";
import { apiGet } from "@/lib/api-client";

/**
 * Fiche d'un restaurant, chargée au plus une fois par requête.
 *
 * `generateMetadata` et la page lisent tous deux la fiche ; sans ce cache
 * React, chaque visite compterait deux vues côté API (ADR-013).
 */
export const getRestaurantDetail = cache(async (slug: string) =>
  RestaurantDetailResponseSchema.parse(
    await apiGet(`/restaurants/${encodeURIComponent(slug)}`),
  ),
);

/** Menu d'un restaurant, chargé au plus une fois par requête. */
export const getRestaurantMenu = cache(async (slug: string) =>
  MenuResponseSchema.parse(
    await apiGet(`/restaurants/${encodeURIComponent(slug)}/menu`),
  ),
);
