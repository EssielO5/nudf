import { describe, expect, it } from "vitest";
import {
  AdminPlanListResponseSchema,
  AssignRestaurantPlanPayloadSchema,
  RestaurantStatsResponseSchema,
  RestaurantSubscriptionResponseSchema,
} from "@nudf/shared-types";

/**
 * Contrat des plans et abonnements (ticket #85, ADR-033).
 *
 * Le prix et le nom viennent toujours du serveur. La charge d'assignation ne
 * porte qu'un code de plan : un prix, une devise ou une donnée carte sont
 * refusés avant l'appel.
 */
describe("contrat plans et abonnement", () => {
  it("valide un catalogue admin avec prix, période et limites", () => {
    const parsed = AdminPlanListResponseSchema.parse({
      data: [
        {
          id: 1,
          code: "free",
          name: "Gratuit",
          price: 0,
          currency: "XOF",
          period: "none",
          is_free: true,
          limits: {},
          is_active: true,
          created_at: "2026-11-29T10:00:00.000000Z",
          updated_at: "2026-11-29T10:00:00.000000Z",
        },
      ],
    });

    expect(parsed.data[0]?.code).toBe("free");
    expect(parsed.data[0]?.limits).toEqual({});
  });

  it("valide l'abonnement courant du restaurateur", () => {
    const parsed = RestaurantSubscriptionResponseSchema.parse({
      subscription: {
        plan: {
          code: "free",
          name: "Gratuit",
          price: 0,
          currency: "XOF",
          period: "none",
          is_free: true,
        },
        status: "active",
        is_active: true,
        billing: "none",
        starts_at: "2026-11-29T10:00:00.000000Z",
        ends_at: null,
      },
    });

    expect(parsed.subscription.status).toBe("active");
    expect(parsed.subscription.billing).toBe("none");
    expect(parsed.subscription.ends_at).toBeNull();
  });

  it("refuse un statut ou une période hors contrat", () => {
    expect(() =>
      RestaurantSubscriptionResponseSchema.parse({
        subscription: {
          plan: {
            code: "free",
            name: "Gratuit",
            price: 0,
            currency: "XOF",
            period: "week",
            is_free: true,
          },
          status: "active",
          is_active: true,
          billing: "none",
          starts_at: null,
          ends_at: null,
        },
      }),
    ).toThrow();

    expect(() =>
      RestaurantSubscriptionResponseSchema.parse({
        subscription: {
          plan: {
            code: "free",
            name: "Gratuit",
            price: 0,
            currency: "XOF",
            period: "none",
            is_free: true,
          },
          status: "paid",
          is_active: true,
          billing: "none",
          starts_at: null,
          ends_at: null,
        },
      }),
    ).toThrow();
  });

  it("accepte un plan de test non gratuit sans facturation automatique", () => {
    const payload = {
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
      from: "2026-11-23",
      to: "2026-11-29",
      currency: "XOF" as const,
      plan: {
        code: "plan-test",
        name: "Plan de test",
        price: 1,
        currency: "XOF",
        period: "month" as const,
        is_free: false,
        billing: "none" as const,
        status: "active" as const,
      },
      totals: { views: 0, clicks: 0, orders: 0, revenue: 0 },
      daily: [],
    };

    expect(RestaurantStatsResponseSchema.parse(payload).plan.price).toBe(1);
    expect(() =>
      RestaurantStatsResponseSchema.parse({
        ...payload,
        plan: { ...payload.plan, status: "paid" },
      }),
    ).toThrow();
  });

  it("n'accepte que le code du plan à l'assignation", () => {
    expect(() =>
      AssignRestaurantPlanPayloadSchema.parse({ plan: "free" }),
    ).not.toThrow();

    expect(() =>
      AssignRestaurantPlanPayloadSchema.parse({
        plan: "free",
        price: 1,
      }),
    ).toThrow();

    expect(() =>
      AssignRestaurantPlanPayloadSchema.parse({
        plan: "free",
        currency: "EUR",
      }),
    ).toThrow();

    expect(() =>
      AssignRestaurantPlanPayloadSchema.parse({
        plan: "free",
        name: "Plan falsifié",
      }),
    ).toThrow();
  });
});
