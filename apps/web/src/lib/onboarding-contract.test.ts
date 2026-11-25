import { describe, expect, it } from "vitest";
import {
  AdminRestaurantListResponseSchema,
  RestaurantOnboardingResponseSchema,
  RestaurantOnboardingStateSchema,
} from "@nudf/shared-types";

/**
 * Contrat d'onboarding (ticket #60, ADR-027).
 *
 * Les réponses privées portent un statut fermé et le motif de décision. Un
 * statut inconnu doit être refusé plutôt que rendu par erreur.
 */

const restaurant = {
  id: 12,
  name: "Chez Awa",
  slug: "chez-awa",
  description: "Cuisine de quartier.",
  phone: "+2290123456789",
  email: "contact@example.test",
  address: "12 rue des Palmiers",
  city: "Cotonou",
  country: "BJ",
  cuisine_type: "Béninoise",
  price_range: "2",
  is_active: true,
  onboarding_status: "pending" as const,
  onboarding_reason: null,
  onboarding_reviewed_at: null,
  created_at: "2026-11-25T10:00:00+00:00",
  updated_at: "2026-11-25T10:00:00+00:00",
};

describe("contrat onboarding", () => {
  it("accepte l'absence de fiche", () => {
    expect(
      RestaurantOnboardingStateSchema.parse({ restaurant: null }),
    ).toEqual({ restaurant: null });
  });

  it("accepte une fiche en attente avec un motif nul", () => {
    const parsed = RestaurantOnboardingStateSchema.parse({ restaurant });

    expect(parsed.restaurant?.onboarding_status).toBe("pending");
    expect(parsed.restaurant?.onboarding_reason).toBeNull();
  });

  it("refuse un statut inconnu", () => {
    expect(() =>
      RestaurantOnboardingResponseSchema.parse({
        restaurant: { ...restaurant, onboarding_status: "validated" },
      }),
    ).toThrow();
  });

  it("accepte une liste admin avec propriétaire", () => {
    const parsed = AdminRestaurantListResponseSchema.parse({
      data: [
        {
          ...restaurant,
          is_verified: false,
          is_demo: false,
          owner: {
            id: 3,
            name: "Awa",
            email: "awa@example.test",
            phone: null,
          },
        },
      ],
      meta: {
        current_page: 1,
        total: 1,
        per_page: 15,
        last_page: 1,
        prev: null,
        next: null,
      },
    });

    expect(parsed.data[0]?.owner?.name).toBe("Awa");
    expect(parsed.meta.total).toBe(1);
  });
});
