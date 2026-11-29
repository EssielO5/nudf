import { describe, expect, it } from "vitest";
import { PaymentStatusResponseSchema } from "@nudf/shared-types";
import {
  mergePaymentContext,
  type PaymentContext,
} from "@/lib/payment-client";

const minimalResponse = {
  order: {
    reference: "NUD-20261129-PAIEMENT01",
    status: "pending" as const,
    is_guest: true,
    payment_status: "pending",
    paid_at: null,
  },
  payment: {
    reference: "PAY-20261129-AAAAAAAAAA",
    status: "pending" as const,
    amount: 2500,
    currency: "XOF" as const,
    expires_at: "2026-11-29T12:30:00.000Z",
    paid_at: null,
    refund_required: false,
    checkout_url: null,
    status_url: null,
    retry_url: null,
  },
};

const storedContext: PaymentContext = {
  order: minimalResponse.order,
  payment: {
    ...minimalResponse.payment,
    status_url: "https://api.test/status-signee",
    retry_url: "https://api.test/retry-signee",
  },
};

describe("PaymentStatusResponseSchema", () => {
  it("accepte la reponse minimale sans PII ni liens re-signes", () => {
    const parsed = PaymentStatusResponseSchema.parse(minimalResponse);

    expect(parsed.order.reference).toBe(minimalResponse.order.reference);
    expect(parsed.payment.status_url).toBeNull();
    expect(parsed.payment.retry_url).toBeNull();
  });
});

describe("mergePaymentContext", () => {
  it("conserve les URLs signees quand une lecture de statut ne les renvoie pas", () => {
    const parsed = PaymentStatusResponseSchema.parse(minimalResponse);
    const merged = mergePaymentContext(storedContext, parsed);

    expect(merged.payment.status_url).toBe(storedContext.payment.status_url);
    expect(merged.payment.retry_url).toBe(storedContext.payment.retry_url);
    expect(merged.payment.status).toBe("pending");
    expect(merged.order.reference).toBe(minimalResponse.order.reference);
  });

  it("adopte les URLs de la nouvelle tentative quand la relance les renvoie", () => {
    const retryResponse = PaymentStatusResponseSchema.parse({
      ...minimalResponse,
      payment: {
        ...minimalResponse.payment,
        reference: "PAY-20261129-BBBBBBBBBB",
        checkout_url: "https://fake-payments.test/checkout/FAKE-NEW",
        status_url: "https://api.test/status-nouvelle",
        retry_url: "https://api.test/retry-nouvelle",
      },
    });

    const merged = mergePaymentContext(storedContext, retryResponse);

    expect(merged.payment.reference).toBe("PAY-20261129-BBBBBBBBBB");
    expect(merged.payment.checkout_url).toBe(
      "https://fake-payments.test/checkout/FAKE-NEW",
    );
    expect(merged.payment.status_url).toBe("https://api.test/status-nouvelle");
    expect(merged.payment.retry_url).toBe("https://api.test/retry-nouvelle");
  });
});
