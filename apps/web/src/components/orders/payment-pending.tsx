"use client";

import { Loader2, Smartphone } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState } from "react";
import type { Order } from "@nudf/shared-types";
import { formatPriceFcfa } from "@/lib/format";
import { isFailedPaymentStatus } from "@/lib/order-status";
import { orderErrorMessage, rememberOrder } from "@/lib/order-client";
import {
  rememberPaymentContext,
  startOrderPayment,
} from "@/lib/payment-client";

/**
 * Reprise du paiement en ligne (ticket #82, ADR-032).
 *
 * La commande porte déjà une URL signée de démarrage : la page n'a besoin ni
 * du téléphone ni d'un cookie. Le bouton crée (ou reprend) l'intention et
 * redirige vers FedaPay.
 */
export function PaymentPendingPanel({
  order,
  notice = false,
}: {
  order: Order;
  notice?: boolean;
}): React.JSX.Element {
  const t = useTranslations("Order");
  const [paying, setPaying] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const failed = isFailedPaymentStatus(order.payment?.status);

  async function handlePay(): Promise<void> {
    if (order.payment_start_url === null || paying) {
      return;
    }

    setPaying(true);
    setError(null);

    try {
      const intent = await startOrderPayment(order.payment_start_url);

      if (intent.payment.checkout_url === null) {
        throw new Error("checkout_url_absent");
      }

      rememberPaymentContext({
        order: intent.order,
        payment: intent.payment,
      });
      rememberOrder(intent.order);
      window.location.assign(intent.payment.checkout_url);
    } catch (exception: unknown) {
      setError(orderErrorMessage(exception, t("payment_error")));
      setPaying(false);
    }
  }

  return (
    <section
      aria-labelledby="payment-pending-title"
      data-testid="payment-pending"
      data-payment-state={failed ? "failed" : "pending"}
      className="border border-primary/40 bg-primary/5 p-5"
    >
      <h2
        id="payment-pending-title"
        className="flex items-center gap-2 font-display text-xl font-bold"
      >
        <Smartphone size={20} aria-hidden="true" className="text-primary" />
        {failed ? t("payment_retry_title") : t("payment_pending_title")}
      </h2>
      <p className="mt-2 text-sm leading-relaxed">
        {failed
          ? t("payment_retry_body", { price: formatPriceFcfa(order.total) })
          : t("payment_pending_body", { price: formatPriceFcfa(order.total) })}
      </p>
      <p className="mt-2 text-xs leading-relaxed text-muted-foreground">
        {t("payment_secure_notice")}
      </p>
      {notice ? (
        <p
          role="alert"
          className="mt-3 border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
        >
          {t("payment_unavailable")}
        </p>
      ) : null}
      {error === null ? null : (
        <p
          role="alert"
          className="mt-3 border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
        >
          {error}
        </p>
      )}
      <button
        type="button"
        onClick={handlePay}
        aria-disabled={paying || order.payment_start_url === null}
        data-testid="payment-pay"
        className={`mt-4 inline-flex min-h-11 items-center justify-center gap-2 bg-primary px-5 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 ${
          paying || order.payment_start_url === null
            ? "cursor-wait opacity-70"
            : ""
        }`}
      >
        {paying ? (
          <Loader2 size={16} aria-hidden="true" className="animate-spin" />
        ) : null}
        {paying
          ? t("payment_redirecting")
          : failed
            ? t("payment_retry")
            : t("payment_pay")}
      </button>
    </section>
  );
}
