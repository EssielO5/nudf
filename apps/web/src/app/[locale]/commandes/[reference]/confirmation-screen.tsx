"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { CheckCircle2, Clock, XCircle } from "lucide-react";
import { useTranslations } from "next-intl";
import type { Order } from "@nudf/shared-types";
import { OrderLookup } from "@/components/orders/order-lookup";
import { OrderSummary } from "@/components/orders/order-summary";
import { PaymentPendingPanel } from "@/components/orders/payment-pending";
import { recallOrder } from "@/lib/order-client";
import { isOrderPaid } from "@/lib/order-status";
import { recallPaymentContext } from "@/lib/payment-client";

/**
 * Confirmation de commande (ticket #72).
 *
 * La réponse de création est gardée dans l'onglet courant ; un rechargement
 * la retrouve. Un autre onglet ou appareil passe par la recherche référence +
 * téléphone, sans exposer la commande dans l'URL.
 */
export function ConfirmationScreen({
  locale,
  reference,
  paymentUnavailable = false,
}: {
  locale: string;
  reference: string;
  paymentUnavailable?: boolean;
}): React.JSX.Element {
  const t = useTranslations("Order");
  const [order, setOrder] = useState<Order | null>(null);
  const [loaded, setLoaded] = useState(false);

  useEffect(() => {
    const paymentContext = recallPaymentContext();

    // Le contexte de paiement est plus récent que la commande mémorisée à la
    // création : après un retour FedaPay, il porte le statut payé.
    setOrder(
      paymentContext !== null &&
        paymentContext.order.reference === reference
        ? paymentContext.order
        : recallOrder(reference),
    );
    setLoaded(true);
  }, [reference]);

  if (!loaded) {
    return (
      <main className="container py-10">
        <p className="text-sm text-muted-foreground">{t("loading")}</p>
      </main>
    );
  }

  if (order === null) {
    return (
      <main className="container py-10">
        <h1 className="font-display text-4xl font-extrabold">
          {t("lookup_title")}
        </h1>
        <div className="mt-6">
          <OrderLookup locale={locale} initialReference={reference} />
        </div>
        <p className="mt-4 max-w-prose text-sm text-muted-foreground">
          {t("account_lookup_hint")}{" "}
          <Link
            href={`/${locale}/compte`}
            className="font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("account_link")}
          </Link>
        </p>
        <Link
          href={`/${locale}`}
          className="mt-8 inline-flex min-h-11 items-center text-sm font-semibold underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
          {t("back_home")}
        </Link>
      </main>
    );
  }

  const paymentSucceeded = isOrderPaid(order);
  const cancelled = order.status === "cancelled";
  const onlinePending =
    order.payment_method === "mobile_money" &&
    !paymentSucceeded &&
    !cancelled;
  const refundRequired = order.payment?.refund_required === true;

  return (
    <main className="container py-10">
      <div className="flex items-start gap-3">
        {cancelled ? (
          <XCircle
            size={32}
            aria-hidden="true"
            className="mt-1 shrink-0 text-destructive"
          />
        ) : onlinePending ? (
          <Clock
            size={32}
            aria-hidden="true"
            className="mt-1 shrink-0 text-primary"
          />
        ) : (
          <CheckCircle2
            size={32}
            aria-hidden="true"
            className="motion-stamp mt-1 shrink-0 text-primary"
          />
        )}
        <div>
          <h1 className="font-display text-4xl font-extrabold">
            {cancelled
              ? t("confirmation_title_cancelled")
              : onlinePending
                ? t("confirmation_title_payment")
                : t("confirmation_title")}
          </h1>
          <p className="mt-2 max-w-prose break-words text-sm leading-relaxed text-muted-foreground">
            {cancelled
              ? t("confirmation_intro_cancelled")
              : onlinePending
                ? t("confirmation_intro_payment", {
                    name: order.customer_name ?? t("contact"),
                  })
                : t("confirmation_intro", {
                    name: order.customer_name ?? t("contact"),
                  })}
          </p>
        </div>
      </div>

      <div
        data-testid="confirmation-summary"
        className="motion-page mt-8 max-w-3xl"
      >
        <OrderSummary order={order} locale={locale} />
      </div>

      {onlinePending ? (
        <div className="motion-step mt-6 max-w-3xl">
          <PaymentPendingPanel order={order} notice={paymentUnavailable} />
        </div>
      ) : null}

      {paymentSucceeded && order.payment_method === "mobile_money" ? (
        <p
          data-testid="payment-succeeded"
          className="mt-6 max-w-3xl border border-primary/40 bg-primary/5 p-4 text-sm font-semibold"
        >
          {t("payment_succeeded_notice")}
        </p>
      ) : null}

      {refundRequired ? (
        <p
          data-testid="payment-refund-required"
          className="mt-6 max-w-3xl border border-accent bg-accent/10 p-4 text-sm"
        >
          {t("payment_refund_notice")}
        </p>
      ) : null}

      <div className="mt-8 flex flex-wrap gap-4">
        {order.is_guest ? (
          <Link
            href={`/${locale}/suivi?reference=${encodeURIComponent(order.reference)}`}
            className="inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("track_link")}
          </Link>
        ) : (
          <Link
            href={`/${locale}/compte/commandes/${encodeURIComponent(order.reference)}`}
            className="inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("account_link")}
          </Link>
        )}
        <Link
          href={`/${locale}/restaurants/${order.restaurant.slug}`}
          className="inline-flex min-h-11 items-center border border-border px-4 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
          {t("view_menu")}
        </Link>
        <Link
          href={`/${locale}/restaurants`}
          className="inline-flex min-h-11 items-center text-sm font-semibold underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
          {t("new_order")}
        </Link>
      </div>
    </main>
  );
}
