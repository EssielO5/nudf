"use client";

import Link from "next/link";
import { RefreshCw, Search, XCircle } from "lucide-react";
import { useTranslations } from "next-intl";
import { useState } from "react";
import type { Order } from "@nudf/shared-types";
import { AuthField } from "@/components/auth/auth-field";
import { OrderSummary } from "@/components/orders/order-summary";
import { PaymentPendingPanel } from "@/components/orders/payment-pending";
import { ApiClientError } from "@/lib/api-error";
import {
  cancelOrder,
  normalizePhoneInput,
  orderErrorMessage,
  trackOrder,
} from "@/lib/order-client";
import { isOrderPaid, orderStatusLabelKey } from "@/lib/order-status";

/**
 * Recherche d'une commande invitée par référence et téléphone (tickets #72
 * et #73).
 *
 * Le téléphone voyage dans le corps JSON, jamais dans l'URL. Un couple
 * inconnu reçoit le même message : aucune énumération de références. Après
 * le suivi, le client peut rafraîchir le statut et annuler tant que le
 * restaurant n'a pas accepté.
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
  const [trackedPhone, setTrackedPhone] = useState<string | null>(null);
  const [cancelReason, setCancelReason] = useState("");
  const [pendingAction, setPendingAction] = useState<
    "track" | "refresh" | "cancel" | null
  >(null);
  const pending = pendingAction !== null;
  const busyClass = pending ? "cursor-wait opacity-70" : "";
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [order, setOrder] = useState<Order | null>(null);

  async function handleSubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (pending) {
      return;
    }

    setPendingAction("track");
    setError(null);
    setNotice(null);

    const normalizedPhone = normalizePhoneInput(phone);

    try {
      setOrder(
        await trackOrder({
          reference: reference.trim(),
          phone: normalizedPhone,
        }),
      );
      setTrackedPhone(normalizedPhone);
    } catch (exception: unknown) {
      if (exception instanceof ApiClientError && exception.status === 404) {
        setError(t("track_not_found"));
      } else {
        setError(orderErrorMessage(exception, t("track_error")));
      }
    } finally {
      setPendingAction(null);
    }
  }

  async function handleRefresh(): Promise<void> {
    if (order === null || trackedPhone === null || pending) {
      return;
    }

    setPendingAction("refresh");
    setError(null);
    setNotice(null);

    try {
      const next = await trackOrder({
        reference: order.reference,
        phone: trackedPhone,
      });

      setNotice(
        next.status === order.status
          ? t("refresh_success")
          : t("status_changed", { status: t(orderStatusLabelKey(next)) }),
      );
      setOrder(next);
    } catch (exception: unknown) {
      setError(orderErrorMessage(exception, t("track_error")));
    } finally {
      setPendingAction(null);
    }
  }

  async function handleCancel(): Promise<void> {
    if (order === null || trackedPhone === null || pending) {
      return;
    }

    setPendingAction("cancel");
    setError(null);
    setNotice(null);

    try {
      const cancelled = await cancelOrder({
        reference: order.reference,
        phone: trackedPhone,
        reason: cancelReason.trim() === "" ? null : cancelReason.trim(),
      });
      setOrder(cancelled);
      setCancelReason("");
      setNotice(t("cancel_success"));
    } catch (exception: unknown) {
      setError(orderErrorMessage(exception, t("cancel_error")));
    } finally {
      setPendingAction(null);
    }
  }

  if (order !== null) {
    const onlinePending =
      order.payment_method === "mobile_money" &&
      !isOrderPaid(order) &&
      order.status !== "cancelled";

    return (
      <div className="motion-page flex flex-col gap-6">
        {notice === null ? null : (
          <p
            role="status"
            data-testid="order-notice"
            className="motion-step border border-primary/40 bg-primary/5 p-3 text-sm text-foreground"
          >
            {notice}
          </p>
        )}

        {error === null ? null : (
          <p
            role="alert"
            className="motion-step border border-destructive/40 bg-destructive/5 p-3 text-sm text-destructive"
          >
            {error}
          </p>
        )}

        <OrderSummary order={order} locale={locale} />

        {onlinePending ? <PaymentPendingPanel order={order} /> : null}

        {order.status === "pending" ? (
          <section
            aria-labelledby="order-cancel-title"
            className="border border-border bg-card p-5"
          >
            <h2
              id="order-cancel-title"
              className="font-display text-xl font-bold"
            >
              {t("cancel_title")}
            </h2>
            <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
              {t("cancel_hint")}
            </p>
            <label
              htmlFor="order-cancel-reason"
              className="mt-4 block text-sm font-semibold"
            >
              {t("cancel_reason_label")}
            </label>
            <textarea
              id="order-cancel-reason"
              value={cancelReason}
              onChange={(event) => setCancelReason(event.target.value)}
              maxLength={500}
              rows={2}
              className="mt-1 w-full border border-border bg-background p-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            />
            <button
              type="button"
              onClick={handleCancel}
              aria-disabled={pending}
              className={`mt-3 inline-flex min-h-11 items-center gap-2 border border-destructive px-4 text-sm font-bold text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 ${busyClass}`}
            >
              <XCircle size={16} aria-hidden="true" />
              {pendingAction === "cancel"
                ? t("cancel_pending")
                : t("cancel_submit")}
            </button>
          </section>
        ) : null}

        <div className="flex flex-wrap gap-4">
          <button
            type="button"
            onClick={handleRefresh}
            aria-disabled={pending}
            className={`inline-flex min-h-11 items-center gap-2 border border-border px-4 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 ${busyClass}`}
          >
            <RefreshCw size={16} aria-hidden="true" />
            {pendingAction === "refresh" ? t("refresh_pending") : t("refresh")}
          </button>
          <Link
            href={`/${locale}/restaurants`}
            className="inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("new_order")}
          </Link>
          <button
            type="button"
            onClick={() => {
              setOrder(null);
              setNotice(null);
              setError(null);
            }}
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
        aria-disabled={pending}
        className={`mt-5 inline-flex min-h-11 items-center gap-2 bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 ${busyClass}`}
      >
        <Search size={16} aria-hidden="true" />
        {pending ? t("track_pending") : t("track_submit")}
      </button>
    </form>
  );
}
