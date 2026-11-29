import { describe, expect, it } from "vitest";
import {
  OpeningHoursSchema,
  RestaurantListResponseSchema,
  RestaurantSchema,
  RestaurantStatsResponseSchema,
} from "@nudf/shared-types";

/**
 * Contrat partagé après le passage à zod 4 (#41) : `z.record` exige
 * désormais la clé et la valeur, et la validation des réponses API doit
 * rester identique. Ces tests couvrent le schéma modifié et un refus.
 */
describe("contrat partagé zod 4", () => {
  it("valide les horaires indexés par jour", () => {
    const parsed = OpeningHoursSchema.parse({
      lundi: { open: "11:00", close: "22:00" },
      mardi: { open: null, close: null },
    });

    expect(parsed.lundi).toEqual({ open: "11:00", close: "22:00" });
  });

  it("refuse une réponse de liste sans méta de pagination", () => {
    expect(() => RestaurantListResponseSchema.parse({ data: [] })).toThrow();
  });

  it("applique les variantes sûres quand une ancienne API les omet", () => {
    expect(RestaurantSchema.shape.card_variant.parse(undefined)).toBe(
      "standard",
    );
    expect(RestaurantSchema.shape.menu_variant.parse(undefined)).toBe(
      "sections",
    );
  });

  it("valide les statistiques restaurateur et refuse un revenu négatif", () => {
    const payload = {
      restaurant: {
        id: 1,
        name: "Le Palais Béninois",
        slug: "le-palais-beninois",
        onboarding_status: "approved" as const,
        is_active: true,
        is_public: true,
        menu_updated_at: "2026-11-24T09:00:00.000000Z",
        freshness_days: 2,
      },
      period: "7d",
      from: "2026-11-16",
      to: "2026-11-22",
      currency: "XOF",
      plan: {
        code: "free",
        name: "Gratuit",
        is_free: true,
        price: 0,
        currency: "XOF",
        period: "none",
        billing: "none",
        status: "active",
      },
      totals: { views: 2, clicks: 1, orders: 1, revenue: 2500 },
      daily: [
        {
          date: "2026-11-22",
          views: 2,
          clicks: 1,
          orders: 1,
          revenue: 2500,
        },
      ],
    };

    expect(RestaurantStatsResponseSchema.parse(payload).totals.revenue).toBe(
      2500,
    );
    expect(
      RestaurantStatsResponseSchema.parse(payload).plan.code,
    ).toBe("free");
    expect(() =>
      RestaurantStatsResponseSchema.parse({
        ...payload,
        totals: { ...payload.totals, revenue: -1 },
      }),
    ).toThrow();
  });

  it("valide un plan de test non gratuit sans facturation automatique", () => {
    const stats = {
      restaurant: {
        id: 1,
        name: "Chez Awa",
        slug: "chez-awa",
        onboarding_status: "approved" as const,
        is_active: true,
        is_public: true,
        menu_updated_at: null,
        freshness_days: null,
      },
      period: "7d" as const,
      from: "2026-11-16",
      to: "2026-11-22",
      currency: "XOF" as const,
      plan: {
        code: "plan-test",
        name: "Plan de test",
        is_free: false,
        price: 1,
        currency: "XOF",
        period: "month" as const,
        billing: "none" as const,
        status: "active" as const,
      },
      totals: { views: 0, clicks: 0, orders: 0, revenue: 0 },
      daily: [],
    };

    expect(RestaurantStatsResponseSchema.parse(stats).plan.code).toBe(
      "plan-test",
    );
    expect(() =>
      RestaurantStatsResponseSchema.parse({
        ...stats,
        plan: { ...stats.plan, billing: "monthly" },
      }),
    ).toThrow();
    expect(() =>
      RestaurantStatsResponseSchema.parse({
        ...stats,
        plan: { ...stats.plan, period: "week" },
      }),
    ).toThrow();
    expect(() =>
      RestaurantStatsResponseSchema.parse({
        ...stats,
        plan: { ...stats.plan, status: "paid" },
      }),
    ).toThrow();
    expect(() =>
      RestaurantStatsResponseSchema.parse({
        ...stats,
        restaurant: { ...stats.restaurant, onboarding_status: "validated" },
      }),
    ).toThrow();
  });
});
