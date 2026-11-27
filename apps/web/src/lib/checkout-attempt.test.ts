import { describe, expect, it } from "vitest";
import {
  checkoutAttemptKey,
  checkoutFingerprint,
  clearCheckoutAttempt,
} from "@/lib/checkout-attempt";
import type { PlaceOrderPayload } from "@nudf/shared-types";

const payload: Omit<PlaceOrderPayload, "idempotency_key"> = {
  restaurant_id: 7,
  fulfillment_type: "pickup",
  customer_name: "Awa Sossou",
  customer_phone: "+2290123456789",
  delivery_address: null,
  delivery_notes: null,
  payment_method: "cash",
  items: [{ dish_id: 4, quantity: 2, unit_price: 2500 }],
};

function memoryStorage(): Storage {
  const values = new Map<string, string>();

  return {
    get length() {
      return values.size;
    },
    clear: () => values.clear(),
    getItem: (key: string) => values.get(key) ?? null,
    key: (index: number) => [...values.keys()][index] ?? null,
    removeItem: (key: string) => {
      values.delete(key);
    },
    setItem: (key: string, value: string) => {
      values.set(key, value);
    },
  };
}

describe("tentative de commande et idempotence (#72)", () => {
  it("garde la même clé après un rechargement pour un payload identique", async () => {
    const storage = memoryStorage();
    const fingerprint = await checkoutFingerprint(payload);

    const first = checkoutAttemptKey(fingerprint, () => "cle-initiale", storage);
    const afterReload = checkoutAttemptKey(
      fingerprint,
      () => "cle-nouvelle",
      storage,
    );

    expect(first).toBe("cle-initiale");
    expect(afterReload).toBe("cle-initiale");
  });

  it("crée une nouvelle clé quand le payload change", async () => {
    const storage = memoryStorage();
    const first = checkoutAttemptKey(
      await checkoutFingerprint(payload),
      () => "cle-initiale",
      storage,
    );

    const changed = checkoutAttemptKey(
      await checkoutFingerprint({
        ...payload,
        customer_phone: "+2290199999999",
      }),
      () => "cle-nouvelle",
      storage,
    );

    expect(first).toBe("cle-initiale");
    expect(changed).toBe("cle-nouvelle");
  });

  it("efface la tentative après un succès", async () => {
    const storage = memoryStorage();
    const fingerprint = await checkoutFingerprint(payload);

    checkoutAttemptKey(fingerprint, () => "cle-initiale", storage);
    clearCheckoutAttempt(storage);

    expect(
      checkoutAttemptKey(fingerprint, () => "cle-nouvelle", storage),
    ).toBe("cle-nouvelle");
  });

  it("ignore un stockage corrompu", () => {
    const storage = memoryStorage();
    storage.setItem("nudf.checkout-attempt.v1", "{");

    expect(
      checkoutAttemptKey("empreinte", () => "cle-de-secours", storage),
    ).toBe("cle-de-secours");
  });

  it("ne stocke aucune PII en clair dans l'empreinte", async () => {
    const storage = memoryStorage();
    const payloadWithPii: Omit<PlaceOrderPayload, "idempotency_key"> = {
      ...payload,
      delivery_address: "12 rue des Palmiers, Cotonou",
      delivery_notes: "Sans piment, merci.",
    };
    const fingerprint = await checkoutFingerprint(payloadWithPii);

    checkoutAttemptKey(fingerprint, () => "cle-initiale", storage);

    const raw = storage.getItem("nudf.checkout-attempt.v1") ?? "";

    for (const value of [
      "Awa Sossou",
      "+2290123456789",
      "12 rue des Palmiers",
      "Sans piment",
    ]) {
      expect(fingerprint).not.toContain(value);
      expect(raw).not.toContain(value);
    }
  });
});
