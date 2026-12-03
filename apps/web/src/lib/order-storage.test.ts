import { beforeEach, describe, expect, it, vi } from "vitest";
import { OrderResponseSchema, type Order } from "@nudf/shared-types";

/**
 * Minimisation des PII de commande dans sessionStorage (ticket #81,
 * checklist sécurité §8). Seuls les champs d'affichage sont gardés : jamais
 * nom, téléphone, adresse ni note.
 */

const store = new Map<string, string>();

const order: Order = OrderResponseSchema.parse({
  order: {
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
        dish_name: "Pâte",
        quantity: 2,
        unit_price: 250000,
        total_price: 500000,
      },
    ],
    timeline: [{ status: "pending", at: "2026-11-27T10:00:00.000Z" }],
    created_at: "2026-11-27T10:00:00.000Z",
  },
}).order;

let recallOrder: typeof import("@/lib/order-client").recallOrder;
let rememberOrder: typeof import("@/lib/order-client").rememberOrder;

beforeEach(async () => {
  store.clear();
  vi.resetModules();
  ({ recallOrder, rememberOrder } = await import("@/lib/order-client"));
  vi.stubGlobal("window", {
    sessionStorage: {
      getItem: (key: string) => store.get(key) ?? null,
      setItem: (key: string, value: string) => void store.set(key, value),
      removeItem: (key: string) => void store.delete(key),
    },
  });
});

describe("commande gardée dans l'onglet", () => {
  it("n'écrit ni nom, ni téléphone, ni adresse, ni note", () => {
    rememberOrder(order);

    const raw = [...store.values()].join("\n");

    expect(raw).not.toContain("Awa Sossou");
    expect(raw).not.toContain("+229******89");
    expect(raw).not.toContain("Palmiers, Cotonou");
    expect(raw).not.toContain("Sans piment");
    expect(raw).toContain(order.reference);
  });

  it("purge l'ancienne clé qui contenait la commande complète", () => {
    store.set("nudf.last-order.v1", JSON.stringify(order));

    expect(recallOrder(order.reference)).toBeNull();
    expect(store.has("nudf.last-order.v1")).toBe(false);

    store.set("nudf.last-order.v1", JSON.stringify(order));
    rememberOrder(order);
    expect(store.has("nudf.last-order.v1")).toBe(false);
  });

  it("relit après rechargement une commande sans PII", async () => {
    rememberOrder(order);
    vi.resetModules();

    const fresh = await import("@/lib/order-client");
    const recalled = fresh.recallOrder(order.reference);

    expect(recalled?.reference).toBe(order.reference);
    expect(recalled?.total).toBe(550000);
    expect(recalled?.customer_name).toBeNull();
    expect(recalled?.delivery_address).toBeNull();
    expect(recalled?.delivery_notes).toBeNull();
    expect(fresh.recallOrder("NUD-AUTRE")).toBeNull();
  });

  it("ignore un stockage corrompu ou indisponible sans lever d'erreur", () => {
    store.set("nudf.last-order.v2", "{pas du json");
    expect(recallOrder(order.reference)).toBeNull();

    store.set("nudf.last-order.v2", JSON.stringify({ reference: order.reference }));
    expect(recallOrder(order.reference)).toBeNull();

    vi.stubGlobal("window", {
      sessionStorage: {
        getItem: () => {
          throw new Error("stockage indisponible");
        },
        setItem: () => {
          throw new Error("stockage indisponible");
        },
        removeItem: () => {
          throw new Error("stockage indisponible");
        },
      },
    });

    expect(() => rememberOrder(order)).not.toThrow();
    expect(recallOrder("NUD-AUTRE")).toBeNull();
  });
});
