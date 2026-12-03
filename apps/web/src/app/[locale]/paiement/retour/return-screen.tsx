"use client";

import Link from "next/link";
import { CheckCircle2, Loader2, RefreshCw, Smartphone, XCircle } from "lucide-react";
import { useTranslations } from "next-intl";
import { useCallback, useEffect, useRef, useState } from "react";
import type { PaymentStatus } from "@nudf/shared-types";
import { formatPriceFcfa } from "@/lib/format";
import { isFailedPaymentStatus } from "@/lib/order-status";
import {
  orderErrorMessage,
  rememberOrderPaymentStatus,
} from "@/lib/order-client";
import {
  mergePaymentContext,
  recallPaymentContext,
  refreshPaymentStatus,
  rememberPaymentContext,
  retryPayment,
  type PaymentContext,
} from "@/lib/payment-client";

const POLL_INTERVAL_MS = 5000;

const STATUS_TONE: Record<PaymentStatus, string> = {
  pending: "border-accent bg-accent/15 text-foreground",
  approved: "border-primary bg-primary/10 text-primary",
  declined: "border-destructive bg-destructive/5 text-destructive",
  cancelled: "border-destructive bg-destructive/5 text-destructive",
  expired: "border-destructive bg-destructive/5 text-destructive",
  refunded: "border-border bg-muted text-muted-foreground",
};

/**
 * Retour FedaPay (ticket #82, ADR-032).
 *
 * Le statut affiché vient toujours de l'API, qui relit le prestataire par une
 * URL signée. Les paramètres `id` et `status` ajoutés par FedaPay dans l'URL
 * ne sont jamais lus. La page attend, actualise et permet une nouvelle
 * tentative sans redemander le téléphone.
 */
export function PaymentReturnScreen({
  locale,
}: {
  locale: string;
}): React.JSX.Element {
  const t = useTranslations("PaymentReturn");
  const [context, setContext] = useState<PaymentContext | null>(null);
  const [loaded, setLoaded] = useState(false);
  const [refreshing, setRefreshing] = useState(false);
  const [retrying, setRetrying] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const refreshingRef = useRef(false);

  useEffect(() => {
    const recalled = recallPaymentContext();
    // Mode démo : le paiement arrive déjà approuvé, sans relecture. La
    // confirmation de commande doit quand même connaître son statut.
    if (recalled !== null && recalled.payment.status === "approved") {
      rememberOrderPaymentStatus(recalled.order, recalled.payment);
    }
    setContext(recalled);
    setLoaded(true);
  }, []);

  const status = context?.payment.status ?? null;
  const pending = status === "pending";

  const refresh = useCallback(async (): Promise<void> => {
    const current = recallPaymentContext();

    if (current === null || refreshingRef.current) {
      return;
    }

    refreshingRef.current = true;
    setRefreshing(true);
    setError(null);

    try {
      const next = await refreshPaymentStatus(current.payment.status_url);
      const merged = mergePaymentContext(current, next);

      rememberPaymentContext(merged);
      rememberOrderPaymentStatus(merged.order, merged.payment);
      setContext(merged);
    } catch (exception: unknown) {
      setError(orderErrorMessage(exception, t("error")));
    } finally {
      refreshingRef.current = false;
      setRefreshing(false);
    }
  }, [t]);

  useEffect(() => {
    if (!pending) {
      return;
    }

    const timer = window.setInterval(() => {
      void refresh();
    }, POLL_INTERVAL_MS);

    return () => window.clearInterval(timer);
  }, [pending, status, refresh]);

  useEffect(() => {
    if (!loaded || !pending) {
      return;
    }

    void refresh();
    // Une seule lecture à l'ouverture ; l'effet suivant programme l'attente.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [loaded]);

  async function handleRetry(): Promise<void> {
    const current = recallPaymentContext();

    if (current === null || retrying) {
      return;
    }

    setRetrying(true);
    setError(null);

    try {
      const next = await retryPayment(current.payment.retry_url);
      const merged = mergePaymentContext(current, next);

      rememberPaymentContext(merged);
      rememberOrderPaymentStatus(merged.order, merged.payment);

      if (next.payment.checkout_url !== null) {
        window.location.assign(next.payment.checkout_url);
        return;
      }

      setContext(merged);
    } catch (exception: unknown) {
      setError(orderErrorMessage(exception, t("error")));
      setRetrying(false);
    }
  }

  if (!loaded) {
    return (
      <main className="container py-10">
        <p className="text-sm text-muted-foreground">{t("loading")}</p>
      </main>
    );
  }

  if (context === null) {
    return (
      <main className="container py-10">
        <div className="flex items-start gap-3">
          <Smartphone size={32} aria-hidden="true" className="mt-1 shrink-0 text-muted-foreground" />
          <div>
            <h1 className="font-display text-4xl font-extrabold">
              {t("missing_title")}
            </h1>
            <p className="mt-2 max-w-prose text-sm leading-relaxed text-muted-foreground">
              {t("missing_body")}
            </p>
          </div>
        </div>
        <Link
          href={`/${locale}/suivi`}
          className="mt-6 inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
          {t("lookup_link")}
        </Link>
      </main>
    );
  }

  const order = context.order;
  const payment = context.payment;
  const orderHref = order.is_guest
    ? `/${locale}/commandes/${encodeURIComponent(order.reference)}`
    : `/${locale}/compte/commandes/${encodeURIComponent(order.reference)}`;

  return (
    <main className="container py-10">
      <div className="flex items-start gap-3">
        <Smartphone size={32} aria-hidden="true" className="mt-1 shrink-0 text-primary" />
        <div>
          <h1 className="font-display text-4xl font-extrabold">{t("title")}</h1>
          <p className="mt-2 max-w-prose text-sm leading-relaxed text-muted-foreground">
            {t("intro")}
          </p>
        </div>
      </div>

      <section
        aria-labelledby="payment-return-status-title"
        className="motion-page mt-8 max-w-3xl border border-border bg-card p-5"
      >
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div>
            <h2
              id="payment-return-status-title"
              className="text-xs font-bold uppercase tracking-wide text-muted-foreground"
            >
              {t("payment_reference")}
            </h2>
            <p className="mt-1 select-all break-all font-mono text-sm font-bold">
              {payment.reference}
            </p>
            <p className="mt-3 text-sm text-muted-foreground">
              {t("order_reference")}{" "}
              <span className="font-mono font-semibold text-foreground">
                {order.reference}
              </span>
            </p>
            <p className="mt-1 text-sm text-muted-foreground">
              {t("amount")}{" "}
              <span className="font-semibold text-foreground">
                {formatPriceFcfa(payment.amount)}
              </span>
            </p>
          </div>
          <span
            data-testid="payment-return-status"
            data-status={payment.status}
            className={`inline-flex min-h-8 items-center border px-3 text-xs font-bold ${
              STATUS_TONE[payment.status]
            }`}
          >
            {t(`status_${payment.status}`)}
          </span>
        </div>

        {error === null ? null : (
          <p
            role="alert"
            className="mt-4 border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
          >
            {error}
          </p>
        )}

        {pending ? (
          <div
            role="status"
            aria-live="polite"
            className="motion-step mt-5 flex items-start gap-3 border border-primary/40 bg-primary/5 p-4 text-sm"
          >
            <Loader2 size={18} aria-hidden="true" className="mt-0.5 shrink-0 animate-spin text-primary" />
            <span>{t("waiting")}</span>
          </div>
        ) : null}

        {payment.status === "approved" ? (
          <div className="motion-step mt-5 flex items-start gap-3 border border-primary/40 bg-primary/5 p-4 text-sm">
            <CheckCircle2 size={18} aria-hidden="true" className="mt-0.5 shrink-0 text-primary" />
            <span>{t("success")}</span>
          </div>
        ) : null}

        {isFailedPaymentStatus(payment.status) ? (
          <div className="motion-step mt-5 flex items-start gap-3 border border-destructive/40 bg-destructive/5 p-4 text-sm">
            <XCircle size={18} aria-hidden="true" className="mt-0.5 shrink-0 text-destructive" />
            <span>{t(`failed_${payment.status}`)}</span>
          </div>
        ) : null}

        {payment.status === "refunded" ? (
          <p className="motion-step mt-5 border border-border bg-muted p-4 text-sm">
            {t("refunded")}
          </p>
        ) : null}

        {payment.refund_required ? (
          <p
            data-testid="payment-refund-required"
            className="mt-4 border border-accent bg-accent/10 p-4 text-sm"
          >
            {t("refund_required")}
          </p>
        ) : null}

        <div className="mt-5 flex flex-wrap gap-3">
          <button
            type="button"
            onClick={() => void refresh()}
            aria-disabled={refreshing}
            className={`inline-flex min-h-11 items-center gap-2 border border-border px-4 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 ${
              refreshing ? "cursor-wait opacity-70" : ""
            }`}
          >
            <RefreshCw size={16} aria-hidden="true" />
            {refreshing ? t("refreshing") : t("refresh")}
          </button>

          {isFailedPaymentStatus(payment.status) &&
          order.status !== "cancelled" ? (
            <button
              type="button"
              onClick={() => void handleRetry()}
              aria-disabled={retrying}
              data-testid="payment-retry"
              className={`inline-flex min-h-11 items-center gap-2 bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 ${
                retrying ? "cursor-wait opacity-70" : ""
              }`}
            >
              {retrying ? (
                <Loader2 size={16} aria-hidden="true" className="animate-spin" />
              ) : null}
              {retrying ? t("retrying") : t("retry")}
            </button>
          ) : null}

          <Link
            href={orderHref}
            className="inline-flex min-h-11 items-center border border-border px-4 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("order_link")}
          </Link>
        </div>

        <p className="mt-4 text-xs leading-relaxed text-muted-foreground">
          {t("secure_note")}
        </p>
      </section>
    </main>
  );
}
