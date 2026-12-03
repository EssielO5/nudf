import { describe, expect, it } from "vitest";
import {
  OpeningHoursPayloadSchema,
  RestaurantProfileResponseSchema,
} from "@nudf/shared-types";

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
  lat: 6.3654,
  lng: 2.4357,
  cuisine_type: "Béninoise",
  price_range: "2",
  cover_image: null,
  logo: null,
  opening_hours: {
    lundi: { open: "11:00", close: "23:00" },
    dimanche: { open: null, close: null },
  },
  onboarding_status: "approved" as const,
  is_active: true,
  is_public: true,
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

  it("expose la position du restaurant ou null sans position", () => {
    const withPosition = RestaurantProfileResponseSchema.parse({
      restaurant: profile,
    });
    const without = RestaurantProfileResponseSchema.parse({
      restaurant: { ...profile, lat: null, lng: null },
    });

    expect(withPosition.restaurant.lat).toBe(6.3654);
    expect(without.restaurant.lng).toBeNull();
  });

  it("refuse une position hors bornes ou absente", () => {
    for (const patch of [
      { lat: 91 },
      { lat: -91 },
      { lng: 181 },
      { lng: -181 },
      { lat: "6.3" },
    ]) {
      expect(() =>
        RestaurantProfileResponseSchema.parse({
          restaurant: { ...profile, ...patch },
        }),
      ).toThrow();
    }

    const withoutLat: Record<string, unknown> = { ...profile };
    delete withoutLat.lat;
    expect(() =>
      RestaurantProfileResponseSchema.parse({ restaurant: withoutLat }),
    ).toThrow();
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

const validHours = {
  lundi: { open: "11:00", close: "23:00" },
  mardi: { open: "11:00", close: "23:00" },
  mercredi: { open: "11:00", close: "23:00" },
  jeudi: { open: "11:00", close: "23:00" },
  vendredi: { open: "18:00", close: "01:30" },
  samedi: { open: "11:00", close: "23:00" },
  dimanche: { open: null, close: null },
};

describe("charge utile des horaires", () => {
  it("accepte une journée fermée et un service après minuit", () => {
    expect(OpeningHoursPayloadSchema.safeParse(validHours).success).toBe(true);
  });

  it("refuse une heure vide ou mal formée", () => {
    const result = OpeningHoursPayloadSchema.safeParse({
      ...validHours,
      lundi: { open: "", close: "23:00" },
    });

    expect(result.success).toBe(false);
    if (result.success) {
      return;
    }
    expect(result.error.issues[0]?.path).toEqual(["lundi", "open"]);
  });

  it("refuse une demi-plage", () => {
    const result = OpeningHoursPayloadSchema.safeParse({
      ...validHours,
      mardi: { open: "11:00", close: null },
    });

    expect(result.success).toBe(false);
    if (result.success) {
      return;
    }
    expect(result.error.issues[0]?.path).toEqual(["mardi", "close"]);
  });

  it("refuse des bornes identiques", () => {
    const result = OpeningHoursPayloadSchema.safeParse({
      ...validHours,
      mercredi: { open: "12:00", close: "12:00" },
    });

    expect(result.success).toBe(false);
    if (result.success) {
      return;
    }
    expect(result.error.issues[0]?.path).toEqual(["mercredi", "close"]);
  });

  it("refuse un jour manquant ou un jour inconnu", () => {
    const sixDays: Partial<typeof validHours> = { ...validHours };
    delete sixDays.dimanche;

    expect(OpeningHoursPayloadSchema.safeParse(sixDays).success).toBe(false);
    expect(
      OpeningHoursPayloadSchema.safeParse({
        ...validHours,
        funday: { open: "10:00", close: "12:00" },
      }).success,
    ).toBe(false);
  });
});
