import { describe, expect, it } from "vitest";
import {
  CancelGuestOrderPayloadSchema,
  ClientOrderListResponseSchema,
  OrderResponseSchema,
  PlaceOrderPayloadSchema,
  RestaurantOrderSchema,
  TrackOrderPayloadSchema,
} from "@nudf/shared-types";

/**
 * Contrat des commandes invitées (ticket #72, ADR-028).
 *
 * Le web valide la charge avant le réseau et la réponse avant le rendu. Les
 * totaux client sont refusés, l'adresse est obligatoire en livraison et les
 * statuts restent une liste fermée.
 */

const order = {
  reference: "NUD-20261127-ABCDEFGHIJ",
  status: "pending",
  fulfillment_type: "restaurant_delivery",
  payment_method: "cash",
  payment_status: "pending",
  paid_at: null,
  payment: null,
  payment_start_url: null,
  refunds: [],
  is_guest: true,
  customer_name: "Awa Sossou",
  customer_phone: "+229******89",
  delivery_address: "12 rue des Palmiers, Cotonou",
  delivery_notes: "Sans piment.",
  cancellation_reason: null,
  subtotal: 500000,
  delivery_fee: 50000,
  total: 550000,
  currency: "XOF",
  restaurant: {
    id: 1,
    name: "Chez Awa",
    slug: "chez-awa",
    phone: "+2290123456789",
    address: "12 rue des Palmiers",
    city: "Cotonou",
    delivery_fee: 50000,
  },
  items: [
    {
      dish_id: 4,
      dish_name: "Pâte + sauce arachide",
      quantity: 2,
      unit_price: 250000,
      total_price: 500000,
    },
  ],
  timeline: [{ status: "pending", at: "2026-11-27T10:00:00.000Z" }],
  created_at: "2026-11-27T10:00:00.000Z",
};

describe("contrat commande invitée", () => {
  it("accepte une commande cash avec une seule ligne et un téléphone masqué", () => {
    const parsed = OrderResponseSchema.parse({ order });

    expect(parsed.order.total).toBe(550000);
    expect(parsed.order.items[0]?.dish_name).toBe("Pâte + sauce arachide");
    expect(parsed.order.timeline[0]?.status).toBe("pending");
  });

  it("refuse un statut hors liste fermée", () => {
    expect(() =>
      OrderResponseSchema.parse({
        order: { ...order, status: "paid" },
      }),
    ).toThrow();
  });

  it("valide l'historique du compte client sans identifiant interne", () => {
    const parsed = ClientOrderListResponseSchema.parse({
      data: [{ ...order, is_guest: false }],
      meta: {
        current_page: 1,
        total: 1,
        per_page: 20,
        last_page: 1,
        prev: null,
        next: null,
      },
    });

    expect(parsed.data[0]?.is_guest).toBe(false);
  });

  it("refuse un total client dans la charge de création", () => {
    expect(() =>
      PlaceOrderPayloadSchema.parse({
        restaurant_id: 1,
        fulfillment_type: "pickup",
        customer_name: "Awa Sossou",
        customer_phone: "+2290123456789",
        delivery_address: null,
        delivery_notes: null,
        payment_method: "cash",
        idempotency_key: "550e8400-e29b-41d4-a716-446655440000",
        items: [{ dish_id: 4, quantity: 1 }],
        total: 1,
      }),
    ).toThrow();
  });

  it("exige une adresse en livraison et l'ignore en retrait", () => {
    const base = {
      restaurant_id: 1,
      customer_name: "Awa Sossou",
      customer_phone: "+2290123456789",
      delivery_notes: null,
      payment_method: "cash" as const,
      idempotency_key: "550e8400-e29b-41d4-a716-446655440000",
      items: [{ dish_id: 4, quantity: 1 }],
    };

    expect(() =>
      PlaceOrderPayloadSchema.parse({
        ...base,
        fulfillment_type: "restaurant_delivery",
        delivery_address: null,
      }),
    ).toThrow();

    expect(() =>
      PlaceOrderPayloadSchema.parse({
        ...base,
        fulfillment_type: "pickup",
        delivery_address: "12 rue des Palmiers",
      }),
    ).not.toThrow();
  });

  it("refuse un plat dupliqué et un moyen de paiement inconnu", () => {
    const base = {
      restaurant_id: 1,
      fulfillment_type: "pickup" as const,
      customer_name: "Awa Sossou",
      customer_phone: "+2290123456789",
      delivery_address: null,
      delivery_notes: null,
      idempotency_key: "550e8400-e29b-41d4-a716-446655440000",
      items: [
        { dish_id: 4, quantity: 1 },
        { dish_id: 4, quantity: 2 },
      ],
    };

    expect(() =>
      PlaceOrderPayloadSchema.parse({ ...base, payment_method: "cash" }),
    ).toThrow();

    expect(() =>
      PlaceOrderPayloadSchema.parse({
        ...base,
        payment_method: "card",
        items: [{ dish_id: 4, quantity: 1 }],
      }),
    ).toThrow();

    expect(() =>
      PlaceOrderPayloadSchema.parse({
        ...base,
        payment_method: "mobile_money",
        items: [{ dish_id: 4, quantity: 1 }],
      }),
    ).not.toThrow();
  });

  it("valide une recherche par référence et téléphone", () => {
    expect(() =>
      TrackOrderPayloadSchema.parse({
        reference: "NUD-20261127-ABCDEFGHIJ",
        phone: "+2290123456789",
      }),
    ).not.toThrow();

    expect(() =>
      TrackOrderPayloadSchema.parse({
        reference: "NUD 20261127 ABCDEFGHIJ",
        phone: "+2290123456789",
      }),
    ).toThrow();
  });

  it("valide une annulation invitée et refuse les champs inconnus", () => {
    expect(() =>
      CancelGuestOrderPayloadSchema.parse({
        reference: "NUD-20261127-ABCDEFGHIJ",
        phone: "+2290123456789",
        reason: "Je change d'avis.",
      }),
    ).not.toThrow();

    expect(() =>
      CancelGuestOrderPayloadSchema.parse({
        reference: "NUD-20261127-ABCDEFGHIJ",
        phone: "+2290123456789",
        status: "cancelled",
      }),
    ).toThrow();
  });

  it("distingue la commande restaurant par son identifiant interne", () => {
    const parsed = RestaurantOrderSchema.parse({
      ...order,
      id: 42,
      customer_phone: "+2290123456789",
      updated_at: "2026-11-27T10:05:00.000Z",
    });

    expect(parsed.id).toBe(42);
    expect(parsed.customer_phone).toBe("+2290123456789");
  });

  it("accepte un motif d'annulation affiché au client", () => {
    const parsed = OrderResponseSchema.parse({
      order: {
        ...order,
        status: "cancelled",
        cancellation_reason: "Rupture de stock.",
        timeline: [
          { status: "pending", action: "created", at: "2026-11-27T10:00:00.000Z" },
          {
            status: "cancelled",
            action: "rejected",
            at: "2026-11-27T10:03:00.000Z",
          },
        ],
      },
    });

    expect(parsed.order.cancellation_reason).toBe("Rupture de stock.");
    expect(parsed.order.timeline[1]?.action).toBe("rejected");
  });

  it("accepte le statut d'un remboursement visible par le client", () => {
    const parsed = OrderResponseSchema.parse({
      order: {
        ...order,
        status: "cancelled",
        refunds: [
          {
            reference: "REF-20261129-ABCDEFGHIJ",
            amount: 550000,
            currency: "XOF",
            method: "mtn_mobile_money",
            channel: "automatic",
            status: "completed",
            requested_at: "2026-11-29T10:00:00.000Z",
            processed_at: "2026-11-29T10:01:00.000Z",
          },
        ],
      },
    });

    expect(parsed.order.refunds[0]?.status).toBe("completed");
    expect(parsed.order.refunds[0]?.amount).toBe(550000);
  });

  it("refuse un statut de remboursement hors liste fermée", () => {
    expect(() =>
      OrderResponseSchema.parse({
        order: {
          ...order,
          refunds: [
            {
              reference: "REF-20261129-ABCDEFGHIJ",
              amount: 550000,
              currency: "XOF",
              method: "mtn_mobile_money",
              channel: "automatic",
              status: "paid",
              requested_at: null,
              processed_at: null,
            },
          ],
        },
      }),
    ).toThrow();
  });
});
