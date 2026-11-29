import { describe, expect, it } from "vitest";
import {
  AdminOrderListResponseSchema,
  AdminOrderResponseSchema,
  AdminOrderResponseWithPaymentsSchema,
  ProcessRefundPayloadSchema,
  StoreRefundPayloadSchema,
  StoreSettlementPayloadSchema,
} from "@nudf/shared-types";

/**
 * Contrat du back-office admin des commandes (ticket #75).
 *
 * La liste reste sans coordonnées ni lignes ; le détail déclare explicitement
 * les champs masqués. Un champ de masquage inconnu est refusé, pour qu'un
 * serveur qui changerait le contrat ne casse pas l'écran en silence.
 */

const restaurant = {
  id: 1,
  name: "Chez Awa",
  slug: "chez-awa",
  phone: "+2290123456789",
  address: "12 rue des Palmiers",
  city: "Cotonou",
  delivery_fee: 50000,
};

const summary = {
  id: 42,
  reference: "NUD-20261127-ABCDEFGHIJ",
  status: "pending",
  fulfillment_type: "restaurant_delivery",
  payment_method: "cash",
  payment_status: "pending",
  is_guest: true,
  total: 550000,
  currency: "XOF",
  restaurant,
  created_at: "2026-11-27T10:00:00.000Z",
};

const detail = {
  ...summary,
  customer_name: "Awa Sossou",
  customer_phone: "+229******89",
  delivery_address: null,
  delivery_notes: null,
  cancellation_reason: null,
  subtotal: 500000,
  delivery_fee: 50000,
  items: [
    {
      dish_id: 4,
      dish_name: "Pâte + sauce arachide",
      quantity: 2,
      unit_price: 250000,
      total_price: 500000,
    },
  ],
  timeline: [{ status: "pending", action: "created", at: "2026-11-27T10:00:00.000Z" }],
  personal_data: {
    revealed: false,
    masked_fields: [
      "customer_phone",
      "delivery_address",
      "delivery_notes",
    ],
  },
  payments: [],
  updated_at: "2026-11-27T10:05:00.000Z",
};

describe("contrat admin commandes", () => {
  it("valide une liste paginée sans coordonnées client", () => {
    const parsed = AdminOrderListResponseSchema.parse({
      data: [summary],
      meta: {
        current_page: 1,
        total: 1,
        per_page: 20,
        last_page: 1,
        prev: null,
        next: null,
      },
    });

    expect(parsed.data[0]?.id).toBe(42);
    expect("customer_name" in (parsed.data[0] ?? {})).toBe(false);
    expect("customer_phone" in (parsed.data[0] ?? {})).toBe(false);
    expect("items" in (parsed.data[0] ?? {})).toBe(false);
  });

  it("valide un détail masqué et une révélation explicite", () => {
    const masked = AdminOrderResponseSchema.parse({ order: detail });

    expect(masked.order.personal_data.revealed).toBe(false);
    expect(masked.order.personal_data.masked_fields).toContain(
      "delivery_address",
    );

    const revealed = AdminOrderResponseSchema.parse({
      order: {
        ...detail,
        customer_phone: "+2290123456789",
        delivery_address: "12 rue des Palmiers, Cotonou",
        delivery_notes: "Sonnez au portail.",
        personal_data: { revealed: true, masked_fields: [] },
      },
    });

    expect(revealed.order.personal_data.revealed).toBe(true);
    expect(revealed.order.delivery_address).toBe("12 rue des Palmiers, Cotonou");
  });

  it("refuse un statut ou un champ masqué hors liste fermée", () => {
    expect(() =>
      AdminOrderResponseSchema.parse({
        order: { ...detail, status: "paid" },
      }),
    ).toThrow();

    expect(() =>
      AdminOrderResponseSchema.parse({
        order: {
          ...detail,
          personal_data: {
            revealed: false,
            masked_fields: ["email"],
          },
        },
      }),
    ).toThrow();

    expect(() =>
      AdminOrderResponseSchema.parse({
        order: {
          ...detail,
          personal_data: {
            revealed: false,
            masked_fields: ["cancellation_reason"],
          },
        },
      }),
    ).not.toThrow();
  });

  it("valide le paiement et le remboursement admin sans donnée carte", () => {
    const parsed = AdminOrderResponseWithPaymentsSchema.parse({
      order: {
        ...detail,
        payments: [
          {
            id: 7,
            reference: "PAY-20261129-ABCDEFGHIJ",
            status: "approved",
            method: "mtn_mobile_money",
            amount: 550000,
            currency: "XOF",
            paid_at: "2026-11-29T10:00:00.000Z",
            refundable_amount: 550000,
            refunds: [
              {
                id: 3,
                payment_id: 7,
                reference: "REF-20261129-ABCDEFGHIJ",
                payment_reference: "PAY-20261129-ABCDEFGHIJ",
                amount: 550000,
                currency: "XOF",
                method: "mtn_mobile_money",
                channel: "automatic",
                status: "completed",
                reason: "Commande annulée.",
                provider_reference: "FAKE-RFD-1",
                failure_reason: null,
                requested_at: "2026-11-29T10:00:00.000Z",
                processed_at: "2026-11-29T10:01:00.000Z",
              },
            ],
          },
        ],
      },
    });

    expect(parsed.order.payments[0]?.refundable_amount).toBe(550000);
    expect(parsed.order.payments[0]?.refunds[0]?.status).toBe("completed");
  });

  it("refuse une donnée carte dans la charge de remboursement", () => {
    expect(() =>
      StoreRefundPayloadSchema.parse({
        amount: 550000,
        reason: "Commande annulée.",
        idempotency_key: "550e8400-e29b-41d4-a716-446655440000",
        card_number: "4242424242424242",
      }),
    ).toThrow();

    expect(() =>
      StoreRefundPayloadSchema.parse({
        amount: 550000,
        reason: "Commande annulée.",
        idempotency_key: "550e8400-e29b-41d4-a716-446655440000",
      }),
    ).not.toThrow();

    expect(() =>
      StoreRefundPayloadSchema.parse({
        amount: 550001,
        reason: "Commande annulée.",
        idempotency_key: "550e8400-e29b-41d4-a716-446655440000",
      }),
    ).toThrow();
  });

  it("valide la clôture d'un remboursement et la charge de reversement", () => {
    expect(() =>
      ProcessRefundPayloadSchema.parse({
        status: "completed",
        provider_reference: "BANK-REF-1",
      }),
    ).not.toThrow();

    expect(() =>
      ProcessRefundPayloadSchema.parse({ status: "paid" }),
    ).toThrow();

    expect(() =>
      StoreSettlementPayloadSchema.parse({
        restaurant_id: 1,
        period_start: "2026-11-01",
        period_end: "2026-11-30",
        notes: "Reversement de novembre.",
      }),
    ).not.toThrow();

    expect(() =>
      StoreSettlementPayloadSchema.parse({
        restaurant_id: 1,
        period_start: "2026-11-30",
        period_end: "2026-11-01",
      }),
    ).toThrow();
  });
});
