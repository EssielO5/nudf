"use client";

import Link from "next/link";
import { BadgeCheck, Check, Clock, Copy, MapPin, Phone, X } from "lucide-react";
import { useTranslations } from "next-intl";
import { useEffect, useRef, useState } from "react";
import type { Order, OrderStatus } from "@nudf/shared-types";
import { OrderStatusRail } from "@/components/orders/order-status-rail";
import { copyText } from "@/lib/clipboard";
import { formatDateTime, formatPriceFcfa } from "@/lib/format";
import { isOrderPaid, orderStatusLabelKey } from "@/lib/order-status";

type CopyState = "idle" | "copied" | "failed";

const STATUS_BADGE: Record<OrderStatus, string> = {
  pending: "border-accent bg-accent/15 text-foreground",
  confirmed: "border-primary bg-primary/5 text-primary",
  preparing: "border-primary bg-primary/5 text-primary",
  ready: "border-primary bg-primary/5 text-primary",
  delivered: "border-primary bg-primary text-primary-foreground",
  cancelled: "border-destructive bg-destructive/5 text-destructive",
};

/**
 * Récapitulatif d'une commande, partagé par la confirmation et le suivi
 * (ticket #72). Aucun identifiant interne n'est affiché : la référence
 * publique suffit.
 */
export function OrderSummary({
  order,
  locale,
}: {
  order: Order;
  locale: string;
}): React.JSX.Element {
  const t = useTranslations("Order");
  const cart = useTranslations("Cart");
  const [copyState, setCopyState] = useState<CopyState>("idle");
  const copyInFlight = useRef(false);

  const statusKey = orderStatusLabelKey(order);
  const fulfillment =
    order.fulfillment_type === "pickup"
      ? t("fulfillment_pickup")
      : t("fulfillment_delivery");
  const onlinePayment = order.payment_method === "mobile_money";
  const paymentSucceeded = isOrderPaid(order);
  const refundRequired = order.payment?.refund_required === true;

  useEffect(() => {
    if (copyState === "idle") {
      return;
    }

    const timer = window.setTimeout(
      () => setCopyState("idle"),
      copyState === "copied" ? 2000 : 4000,
    );

    return () => window.clearTimeout(timer);
  }, [copyState]);

  async function handleCopy(): Promise<void> {
    if (copyInFlight.current) {
      return;
    }

    copyInFlight.current = true;

    try {
      const copied = await copyText(order.reference);
      setCopyState(copied ? "copied" : "failed");
    } finally {
      copyInFlight.current = false;
    }
  }

  return (
    <div className="flex flex-col gap-6">
      <section
        aria-labelledby="order-recap-title"
        className="border border-border bg-card p-5"
      >
        <h2 id="order-recap-title" className="sr-only">
          {t("reference")}
        </h2>
        <div className="flex flex-wrap items-start justify-between gap-4">
          <div className="min-w-0">
            <p className="text-xs font-bold uppercase tracking-wide text-muted-foreground">
              {t("reference")}
            </p>
            <div className="mt-1 flex flex-wrap items-center gap-2">
              <p
                className="select-all break-all font-mono text-lg font-bold tracking-tight sm:text-xl"
                data-testid="order-reference"
              >
                {order.reference}
              </p>
              <button
                type="button"
                onClick={handleCopy}
                aria-label={t("copy_reference")}
                title={t("copy_reference")}
                className={`inline-flex min-h-11 min-w-11 items-center justify-center border bg-background transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 ${
                  copyState === "copied"
                    ? "border-primary text-primary"
                    : copyState === "failed"
                      ? "border-destructive text-destructive"
                      : "border-border text-muted-foreground hover:border-primary hover:text-primary"
                }`}
              >
                {copyState === "copied" ? (
                  <Check size={16} aria-hidden="true" />
                ) : copyState === "failed" ? (
                  <X size={16} aria-hidden="true" />
                ) : (
                  <Copy size={16} aria-hidden="true" />
                )}
              </button>
            </div>
            <p
              role="status"
              aria-live="polite"
              data-testid="copy-status"
              className="sr-only"
            >
              {copyState === "copied"
                ? t("copied")
                : copyState === "failed"
                  ? t("copy_failed")
                  : ""}
            </p>
          </div>
          <span
            data-testid="order-status"
            data-status={order.status}
            className={`inline-flex min-h-8 items-center border px-3 text-xs font-bold ${
              STATUS_BADGE[order.status]
            }`}
          >
            {t(statusKey)}
          </span>
        </div>

        {order.status === "cancelled" ? null : (
          <div className="mt-4 border-t border-border pt-4">
            <OrderStatusRail status={order.status} />
          </div>
        )}

        <dl className="mt-4 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
          <div className="min-w-0">
            <dt className="text-muted-foreground">{t("restaurant")}</dt>
            <dd className="font-semibold">
              <Link
                href={`/${locale}/restaurants/${order.restaurant.slug}`}
                className="underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
              >
                {order.restaurant.name}
              </Link>
            </dd>
          </div>
          <div className="min-w-0">
            <dt className="text-muted-foreground">{t("fulfillment")}</dt>
            <dd className="font-semibold">{fulfillment}</dd>
          </div>
          {order.delivery_address === null ? null : (
            <div className="min-w-0 sm:col-span-2">
              <dt className="text-muted-foreground">{t("address")}</dt>
              <dd className="flex min-w-0 items-start gap-1.5 font-medium">
                <MapPin size={15} aria-hidden="true" className="mt-0.5 shrink-0" />
                <span className="min-w-0 break-words">{order.delivery_address}</span>
              </dd>
            </div>
          )}
          {order.delivery_notes === null ? null : (
            <div className="min-w-0 sm:col-span-2">
              <dt className="text-muted-foreground">{t("notes")}</dt>
              <dd className="break-words font-medium">{order.delivery_notes}</dd>
            </div>
          )}
          <div className="min-w-0">
            <dt className="text-muted-foreground">{t("contact")}</dt>
            <dd className="break-words font-medium">
              {order.customer_name ?? t("contact")}
            </dd>
          </div>
          <div className="min-w-0">
            <dt className="text-muted-foreground">{t("payment")}</dt>
            <dd className="font-medium">
              {onlinePayment ? t("payment_mobile_money") : t("payment_cash")}
              {onlinePayment && order.payment !== null ? (
                <span className="ml-1 text-muted-foreground">
                  ({t(`payment_state_${order.payment.status}`)})
                </span>
              ) : null}
            </dd>
          </div>
        </dl>
      </section>

      <section
        aria-labelledby="order-items-title"
        className="border border-border bg-card p-5"
      >
        <h2 id="order-items-title" className="font-display text-xl font-bold">
          {t("items_title")}
        </h2>
        <ul className="mt-3 flex flex-col border-t border-border">
          {order.items.map((item) => (
            <li
              key={`${item.dish_id}-${item.dish_name}`}
              className="flex items-start justify-between gap-4 border-b border-border py-3"
            >
              <div className="min-w-0">
                <p className="break-words font-bold">{item.dish_name}</p>
                <p className="text-xs text-muted-foreground">
                  {cart("quantity_line", {
                    quantity: item.quantity,
                    price: formatPriceFcfa(item.unit_price),
                  })}
                </p>
              </div>
              <p className="shrink-0 text-sm font-bold">
                {formatPriceFcfa(item.total_price)}
              </p>
            </li>
          ))}
        </ul>

        <dl className="mt-4 flex flex-col gap-1.5 text-sm">
          <div className="flex justify-between gap-3">
            <dt className="text-muted-foreground">{cart("subtotal")}</dt>
            <dd className="font-medium">{formatPriceFcfa(order.subtotal)}</dd>
          </div>
          <div className="flex justify-between gap-3">
            <dt className="text-muted-foreground">{cart("delivery_fee")}</dt>
            <dd className="font-medium">
              {order.delivery_fee === 0
                ? cart("delivery_free")
                : formatPriceFcfa(order.delivery_fee)}
            </dd>
          </div>
          <div className="mt-2 flex justify-between gap-3 border-t border-border pt-2 text-base font-bold">
            <dt>{cart("total")}</dt>
            <dd>{formatPriceFcfa(order.total)}</dd>
          </div>
        </dl>
      </section>

      {order.refunds.length === 0 ? null : (
        <section
          aria-labelledby="order-refunds-title"
          data-testid="order-refunds"
          className="border border-border bg-card p-5"
        >
          <h2
            id="order-refunds-title"
            className="font-display text-xl font-bold"
          >
            {t("refunds_title")}
          </h2>
          <ul className="mt-3 flex flex-col border-t border-border">
            {order.refunds.map((refund) => (
              <li
                key={refund.reference}
                data-testid="order-refund"
                data-refund-reference={refund.reference}
                className="flex flex-col gap-2 border-b border-border py-3 last:border-b-0 sm:flex-row sm:items-start sm:justify-between"
              >
                <div className="min-w-0">
                  <p
                    data-testid="order-refund-status"
                    data-status={refund.status}
                    className="font-bold text-foreground"
                  >
                    {t(`refund_status_${refund.status}`)}
                  </p>
                  <p className="mt-0.5 text-sm text-muted-foreground">
                    {refund.status === "failed"
                      ? t("refund_amount_requested")
                      : t("refund_amount")}{" "}
                    :{" "}
                    <span className="font-semibold text-foreground">
                      {formatPriceFcfa(refund.amount)}
                    </span>
                  </p>
                  {refund.channel === "manual" &&
                  refund.status !== "completed" &&
                  refund.status !== "failed" ? (
                    <p className="mt-0.5 text-xs text-muted-foreground">
                      {t("refund_manual_delay")}
                    </p>
                  ) : null}
                </div>
                <div className="shrink-0 text-xs text-muted-foreground">
                  {refund.requested_at === null ? null : (
                    <p>
                      {t("refund_requested_at", {
                        date: formatDateTime(refund.requested_at, locale),
                      })}
                    </p>
                  )}
                  {refund.processed_at === null ? null : (
                    <p>
                      {t("refund_processed_at", {
                        date: formatDateTime(refund.processed_at, locale),
                      })}
                    </p>
                  )}
                </div>
              </li>
            ))}
          </ul>
        </section>
      )}

      {order.timeline.length === 0 ? null : (
        <section
          aria-labelledby="order-timeline-title"
          className="border border-border bg-card p-5"
        >
          <h2 id="order-timeline-title" className="font-display text-xl font-bold">
            {t("timeline_title")}
          </h2>
          <ol className="mt-3 flex flex-col gap-3">
            {order.timeline.map((entry, index) => (
              <li
                key={`${entry.status}-${entry.at}-${index}`}
                className="flex items-start gap-2 text-sm"
                data-testid="order-timeline-entry"
              >
                <Clock
                  size={15}
                  aria-hidden="true"
                  className="mt-0.5 shrink-0 text-muted-foreground"
                />
                <div>
                  <p className="font-semibold">
                    {entry.action === undefined
                      ? t(`status_${entry.status}`)
                      : t(`action_${entry.action}`)}
                  </p>
                  <p className="text-xs text-muted-foreground">
                    {formatDateTime(entry.at, locale)}
                  </p>
                </div>
              </li>
            ))}
          </ol>
        </section>
      )}

      {order.cancellation_reason === null ? null : (
        <section
          aria-label={t("cancellation_reason")}
          data-testid="order-cancellation-reason"
          className="motion-step border border-destructive/40 bg-destructive/5 p-4 text-sm"
        >
          <p className="font-bold text-destructive">{t("cancellation_reason")}</p>
          <p className="mt-1 break-words text-foreground">
            {order.cancellation_reason}
          </p>
        </section>
      )}

      <section className="border border-primary/40 bg-primary/5 p-4 text-sm">
        <p className="flex items-start gap-2">
          <BadgeCheck size={18} aria-hidden="true" className="mt-0.5 shrink-0" />
          <span>
            {onlinePayment
              ? refundRequired
                ? t("payment_refund_notice")
                : paymentSucceeded
                  ? t("payment_paid_reminder")
                  : t("payment_pending_reminder")
              : t("cash_reminder")}
          </span>
        </p>
        {order.restaurant.phone === null ? null : (
          <p className="mt-2 flex items-center gap-2 text-muted-foreground">
            <Phone size={15} aria-hidden="true" />
            <a
              href={`tel:${order.restaurant.phone}`}
              className="underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("call_restaurant", { name: order.restaurant.name })}
            </a>
          </p>
        )}
      </section>
    </div>
  );
}
