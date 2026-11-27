"use client";

import Link from "next/link";
import { Search } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState } from "react";
import type { Order } from "@nudf/shared-types";
import { AuthField } from "@/components/auth/auth-field";
import { OrderSummary } from "@/components/orders/order-summary";
import { ApiClientError } from "@/lib/api-error";
import {
  normalizePhoneInput,
  orderErrorMessage,
  trackOrder,
} from "@/lib/order-client";

/**
 * Recherche d'une commande invitée par référence et téléphone (ticket #72).
 *
 * Le téléphone voyage dans le corps JSON, jamais dans l'URL. Un couple
 * inconnu reçoit le même message : aucune énumération de références.
 */
export function OrderLookup({
  locale,
  initialReference = "",
}: {
  locale: string;
  initialReference?: string;
}): React.JSX.Element {
  const t = useTranslations("Order");
  const [reference, setReference] = useState(initialReference);
  const [phone, setPhone] = useState("");
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [order, setOrder] = useState<Order | null>(null);

  async function handleSubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (pending) {
      return;
    }

    setPending(true);
    setError(null);

    try {
      setOrder(
        await trackOrder({
          reference: reference.trim(),
          phone: normalizePhoneInput(phone),
        }),
      );
    } catch (exception: unknown) {
      if (exception instanceof ApiClientError && exception.status === 404) {
        setError(t("track_not_found"));
      } else {
        setError(orderErrorMessage(exception, t("track_error")));
      }
    } finally {
      setPending(false);
    }
  }

  if (order !== null) {
    return (
      <div className="flex flex-col gap-6">
        <OrderSummary order={order} locale={locale} />
        <div className="flex flex-wrap gap-4">
          <Link
            href={`/${locale}/restaurants`}
            className="inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("new_order")}
          </Link>
          <button
            type="button"
            onClick={() => setOrder(null)}
            className="inline-flex min-h-11 items-center border border-border px-4 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("track_again")}
          </button>
        </div>
      </div>
    );
  }

  return (
    <form onSubmit={handleSubmit} noValidate className="max-w-xl">
      <p className="text-sm leading-relaxed text-muted-foreground">
        {t("track_intro")}
      </p>
      <div className="mt-5 flex flex-col gap-4">
        <AuthField
          id="track-reference"
          name="reference"
          label={t("reference_label")}
          placeholder={t("reference_placeholder")}
          value={reference}
          onChange={(event) => setReference(event.target.value)}
          autoComplete="off"
          required
        />
        <AuthField
          id="track-phone"
          name="phone"
          type="tel"
          inputMode="tel"
          label={t("phone_label")}
          hint={t("phone_hint")}
          placeholder={t("phone_placeholder")}
          value={phone}
          onChange={(event) => setPhone(event.target.value)}
          autoComplete="tel"
          required
        />
      </div>

      {error === null ? null : (
        <p
          role="alert"
          className="mt-4 border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
        >
          {error}
        </p>
      )}

      <button
        type="submit"
        disabled={pending}
        className="mt-5 inline-flex min-h-11 items-center gap-2 bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70"
      >
        <Search size={16} aria-hidden="true" />
        {pending ? t("track_pending") : t("track_submit")}
      </button>
    </form>
  );
}
