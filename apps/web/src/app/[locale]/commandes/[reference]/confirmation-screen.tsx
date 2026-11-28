"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { CheckCircle2 } from "lucide-react";
import { useTranslations } from "next-intl";
import type { Order } from "@nudf/shared-types";
import { OrderLookup } from "@/components/orders/order-lookup";
import { OrderSummary } from "@/components/orders/order-summary";
import { recallOrder } from "@/lib/order-client";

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
}: {
  locale: string;
  reference: string;
}): React.JSX.Element {
  const t = useTranslations("Order");
  const [order, setOrder] = useState<Order | null>(null);
  const [loaded, setLoaded] = useState(false);

  useEffect(() => {
    setOrder(recallOrder(reference));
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

  return (
    <main className="container py-10">
      <div className="flex items-start gap-3">
        <CheckCircle2
          size={32}
          aria-hidden="true"
          className="motion-stamp mt-1 shrink-0 text-primary"
        />
        <div>
          <h1 className="font-display text-4xl font-extrabold">
            {t("confirmation_title")}
          </h1>
          <p className="mt-2 max-w-prose break-words text-sm leading-relaxed text-muted-foreground">
            {t("confirmation_intro", {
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
