import { describe, expect, it } from "vitest";
import { RestaurantProfileResponseSchema } from "@nudf/shared-types";

/**
 * Contrat du profil restaurateur (ticket #61).
 *
 * La fiche privée porte les horaires et le statut d'onboarding ; un statut
 * inconnu ou un horaire mal formé doit être refusé plutôt que rendu.
 */

const profile = {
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
  opening_hours: {
    lundi: { open: "11:00", close: "23:00" },
    dimanche: { open: null, close: null },
  },
  onboarding_status: "approved" as const,
  is_active: true,
  updated_at: "2026-11-26T10:00:00+00:00",
};

describe("contrat profil restaurant", () => {
  it("accepte une fiche avec une journée fermée", () => {
    const parsed = RestaurantProfileResponseSchema.parse({
      restaurant: profile,
    });

    expect(parsed.restaurant.opening_hours.lundi?.close).toBe("23:00");
    expect(parsed.restaurant.opening_hours.dimanche?.open).toBeNull();
  });

  it("accepte une fiche sans horaires", () => {
    expect(() =>
      RestaurantProfileResponseSchema.parse({
        restaurant: { ...profile, opening_hours: {} },
      }),
    ).not.toThrow();
  });

  it("refuse un statut d'onboarding inconnu", () => {
    expect(() =>
      RestaurantProfileResponseSchema.parse({
        restaurant: { ...profile, onboarding_status: "validated" },
      }),
    ).toThrow();
  });
});
