"use client";

import Link from "next/link";
import { BadgeCheck, Clock, MapPin, Phone } from "lucide-react";
import { useTranslations } from "next-intl";
import type { Order } from "@nudf/shared-types";
import { formatDateTime, formatPriceFcfa } from "@/lib/format";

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

  const statusKey = `status_${order.status}`;
  const fulfillment =
    order.fulfillment_type === "pickup"
      ? t("fulfillment_pickup")
      : t("fulfillment_delivery");

  return (
    <div className="flex flex-col gap-6">
      <section
        aria-labelledby="order-recap-title"
        className="border border-border bg-card p-5"
      >
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p className="text-xs font-bold uppercase tracking-wide text-muted-foreground">
              {t("reference")}
            </p>
            <p className="mt-1 font-mono text-lg font-bold" data-testid="order-reference">
              {order.reference}
            </p>
          </div>
          <span className="inline-flex min-h-8 items-center border border-primary px-3 text-xs font-bold text-primary">
            {t(statusKey)}
          </span>
        </div>

        <dl className="mt-4 grid gap-2 text-sm sm:grid-cols-2">
          <div>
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
          <div>
            <dt className="text-muted-foreground">{t("fulfillment")}</dt>
            <dd className="font-semibold">{fulfillment}</dd>
          </div>
          {order.delivery_address === null ? null : (
            <div className="sm:col-span-2">
              <dt className="text-muted-foreground">{t("address")}</dt>
              <dd className="flex items-start gap-1.5 font-medium">
                <MapPin size={15} aria-hidden="true" className="mt-0.5 shrink-0" />
                {order.delivery_address}
              </dd>
            </div>
          )}
          {order.delivery_notes === null ? null : (
            <div className="sm:col-span-2">
              <dt className="text-muted-foreground">{t("notes")}</dt>
              <dd className="break-words font-medium">{order.delivery_notes}</dd>
            </div>
          )}
          <div>
            <dt className="text-muted-foreground">{t("contact")}</dt>
            <dd className="font-medium">
              {order.customer_name ?? t("contact")}
            </dd>
          </div>
          <div>
            <dt className="text-muted-foreground">{t("payment")}</dt>
            <dd className="font-medium">{t("payment_cash")}</dd>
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
          className="border border-destructive/40 bg-destructive/5 p-4 text-sm"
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
          <span>{t("cash_reminder")}</span>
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
