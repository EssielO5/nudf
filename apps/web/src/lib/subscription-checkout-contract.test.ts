import {
  RestaurantPlansResponseSchema,
  SubscriptionCheckoutResponseSchema,
} from "@nudf/shared-types";
import { describe, expect, it } from "vitest";

const plan = {
  code: "pro",
  name: "Pro",
  price: 1500000,
  currency: "XOF",
  period: "month",
  is_free: false,
};

const subscription = {
  plan,
  status: "active",
  is_active: true,
  billing: "none",
  starts_at: "2026-12-03T10:00:00.000000Z",
  ends_at: null,
};

describe("contrat de souscription démo (ADR-035)", () => {
  it("accepte une souscription payée en démo", () => {
    const parsed = SubscriptionCheckoutResponseSchema.parse({
      subscription,
      payment: {
        reference: "SUB-20261203-ABCDEFGHIJ",
        status: "approved",
        method: "demo",
        amount: 1500000,
        currency: "XOF",
        paid_at: "2026-12-03T10:00:00.000000Z",
      },
    });

    expect(parsed.payment.method).toBe("demo");
  });

  it("refuse un montant nul ou une devise étrangère", () => {
    const base = {
      reference: "SUB-1",
      status: "approved",
      method: "demo",
      paid_at: null,
    };

    expect(() =>
      SubscriptionCheckoutResponseSchema.parse({
        subscription,
        payment: { ...base, amount: 0, currency: "XOF" },
      }),
    ).toThrow();
    expect(() =>
      SubscriptionCheckoutResponseSchema.parse({
        subscription,
        payment: { ...base, amount: 100, currency: "EUR" },
      }),
    ).toThrow();
  });

  it("décrit les offres avec le drapeau du mode démo", () => {
    const parsed = RestaurantPlansResponseSchema.parse({
      plans: [plan],
      demo_mode: true,
    });

    expect(parsed.demo_mode).toBe(true);
    expect(() =>
      RestaurantPlansResponseSchema.parse({ plans: [plan] }),
    ).toThrow();
  });
});
