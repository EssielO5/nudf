"use client";

import { useState } from "react";
import Link from "next/link";
import { useTranslations } from "next-intl";
import type {
  AdminOrderMaskedField,
  AdminOrderWithPayments,
  AdminPayment,
  AdminRefund,
} from "@nudf/shared-types";
import { Button } from "@/components/ui/button";
import { ADMIN_ORDER_STATUS_CLASS } from "@/lib/admin-order-status";
import { revealAdminOrderPersonalData, refreshAdminOrder } from "@/lib/admin-orders-client";
import { processRefund, requestRefund } from "@/lib/admin-refunds-client";
import { formatDateTime, formatPriceFcfa } from "@/lib/format";
import { orderErrorMessage } from "@/lib/order-client";

interface AdminOrderDetailScreenProps {
  locale: string;
  initial: AdminOrderWithPayments;
}

type Notice = { kind: "success" | "error"; text: string };

const PAYMENT_STATUS_KEYS = {
  pending: "payment_status_pending",
  authorized: "payment_status_authorized",
  captured: "payment_status_captured",
  approved: "payment_status_approved",
  paid: "payment_status_paid",
  failed: "payment_status_failed",
  declined: "payment_status_declined",
  cancelled: "payment_status_cancelled",
  expired: "payment_status_expired",
  refunded: "payment_status_refunded",
} as const;

type PaymentStatusKey = keyof typeof PAYMENT_STATUS_KEYS;

const METHOD_KEYS = {
  mtn_mobile_money: "method_mtn_mobile_money",
  moov_money: "method_moov_money",
  celtiis_cash: "method_celtiis_cash",
  card: "method_card",
  other: "method_other",
} as const;

type PaymentMethodKey = keyof typeof METHOD_KEYS;

const REFUND_STATUS_KEYS = {
  processing: "refund_status_processing",
  manual: "refund_status_manual",
  completed: "refund_status_completed",
  failed: "refund_status_failed",
} as const;

type RefundStatusKey = keyof typeof REFUND_STATUS_KEYS;

function newIdempotencyKey(): string {
  const cryptoApi = globalThis.crypto;

  if (typeof cryptoApi?.randomUUID === "function") {
    return cryptoApi.randomUUID();
  }

  return `refund-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

/**
 * Détail admin d'une commande (ticket #75).
 *
 * Le serveur rend les coordonnées masquées. La révélation est une action
 * explicite, journalisée côté API ; l'écran ne propose aucune action de
 * statut, car l'admin ne remplace jamais le restaurant.
 */
export function AdminOrderDetailScreen({
  locale,
  initial,
}: AdminOrderDetailScreenProps): React.JSX.Element {
  const t = useTranslations("AdminOrders");
  const orderT = useTranslations("Order");
  const [order, setOrder] = useState(initial);
  const [pending, setPending] = useState(false);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [refundForms, setRefundForms] = useState<
    Record<number, { amount: string; reason: string }>
  >({});
  const [refundPending, setRefundPending] = useState<number | null>(null);
  const [refundNotice, setRefundNotice] = useState<Notice | null>(null);

  const masked = new Set<AdminOrderMaskedField>(
    order.personal_data.masked_fields,
  );
  const isMasked = (field: AdminOrderMaskedField): boolean =>
    masked.has(field);
  const paymentStatusKey =
    PAYMENT_STATUS_KEYS[order.payment_status as PaymentStatusKey];
  const paymentStatusLabel =
    paymentStatusKey === undefined
      ? order.payment_status
      : t(paymentStatusKey);

  async function handleReveal(): Promise<void> {
    if (pending) {
      return;
    }

    setPending(true);
    setNotice(null);

    try {
      setOrder(await revealAdminOrderPersonalData(order.id));
      setNotice({ kind: "success", text: t("reveal_success") });
    } catch (error: unknown) {
      setNotice({
        kind: "error",
        text: orderErrorMessage(error, t("reveal_error")),
      });
    } finally {
      setPending(false);
    }
  }

  async function handleRefund(payment: AdminPayment): Promise<void> {
    if (refundPending !== null) {
      return;
    }

    const form = refundForms[payment.id] ?? { amount: "", reason: "" };
    const amountFcfa = Number(form.amount.replace(",", "."));

    if (
      !Number.isFinite(amountFcfa) ||
      amountFcfa <= 0 ||
      form.reason.trim().length < 3
    ) {
      setRefundNotice({ kind: "error", text: t("refund_validation") });
      return;
    }

    const amount = Math.round(amountFcfa * 100);

    if (amount > payment.refundable_amount) {
      setRefundNotice({ kind: "error", text: t("refund_amount_too_high") });
      return;
    }

    setRefundPending(payment.id);
    setRefundNotice(null);

    try {
      const refund = await requestRefund(payment.id, {
        amount,
        reason: form.reason.trim(),
        idempotency_key: newIdempotencyKey(),
      });

      setOrder(await refreshAdminOrder(order.id));
      setRefundForms((current) => {
        const next = { ...current };
        delete next[payment.id];
        return next;
      });
      setRefundNotice({
        kind: "success",
        text:
          refund.status === "failed"
            ? t("refund_failed_notice")
            : refund.status === "completed"
              ? t("refund_completed_notice")
              : t("refund_requested_notice"),
      });
    } catch (error: unknown) {
      setRefundNotice({
        kind: "error",
        text: orderErrorMessage(error, t("refund_error")),
      });
    } finally {
      setRefundPending(null);
    }
  }

  async function handleRefundClosure(
    refund: AdminRefund,
    status: "completed" | "failed",
  ): Promise<void> {
    if (refundPending !== null) {
      return;
    }

    setRefundPending(refund.id);
    setRefundNotice(null);

    try {
      await processRefund(refund.id, { status });
      setOrder(await refreshAdminOrder(order.id));
      setRefundNotice({
        kind: "success",
        text:
          status === "completed"
            ? t("refund_completed_notice")
            : t("refund_failed_notice"),
      });
    } catch (error: unknown) {
      setRefundNotice({
        kind: "error",
        text: orderErrorMessage(error, t("refund_error")),
      });
    } finally {
      setRefundPending(null);
    }
  }

  return (
    <main
      data-testid="admin-order-detail"
      className="container flex flex-col gap-6 py-8 md:py-12"
    >
      <div>
        <Link
          href={`/${locale}/admin/commandes`}
          className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        >
          {t("back_list")}
        </Link>
      </div>

      <header className="flex flex-col gap-3">
        <p className="text-xs font-bold uppercase tracking-[0.16em] text-secondary">
          {t("eyebrow")}
        </p>
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="font-display text-3xl font-extrabold leading-tight text-foreground sm:text-4xl">
            {t("detail_title", { reference: order.reference })}
          </h1>
          <span
            className={`inline-flex min-h-8 items-center border px-3 text-xs font-bold ${ADMIN_ORDER_STATUS_CLASS[order.status]}`}
          >
            {orderT(`status_${order.status}`)}
          </span>
        </div>
        <p className="max-w-3xl text-sm leading-relaxed text-muted-foreground">
          {t("detail_intro")}
        </p>
        <p className="max-w-3xl border-l-2 border-primary pl-3 text-sm leading-relaxed text-foreground">
          {t("read_only_notice")}
        </p>
        <p className="text-xs text-muted-foreground">
          {t("created_at", { date: formatDateTime(order.created_at, locale) })}
          {order.updated_at === null
            ? null
            : ` · ${t("updated_at", { date: formatDateTime(order.updated_at, locale) })}`}
        </p>
      </header>

      {notice === null ? null : (
        <p
          role={notice.kind === "error" ? "alert" : "status"}
          data-testid="admin-order-detail-notice"
          className={[
            "border p-3 text-sm leading-relaxed",
            notice.kind === "error"
              ? "border-destructive/40 bg-destructive/10 text-destructive"
              : "border-primary/40 bg-primary/5 text-foreground",
          ].join(" ")}
        >
          {notice.text}
        </p>
      )}

      <div className="grid gap-4 lg:grid-cols-2">
        <section
          aria-labelledby="admin-order-customer-title"
          className="border border-border bg-card p-4 sm:p-5"
        >
          <div className="flex flex-wrap items-start justify-between gap-3">
            <h2
              id="admin-order-customer-title"
              className="font-display text-2xl font-bold text-foreground"
            >
              {t("personal_data_title")}
            </h2>
            {order.personal_data.revealed ? null : (
              <Button
                type="button"
                variant="outline"
                className="min-h-11"
                disabled={pending}
                onClick={() => void handleReveal()}
                data-testid="admin-order-reveal"
              >
                {pending ? t("revealing") : t("reveal")}
              </Button>
            )}
          </div>
          <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
            {t("masked_hint")}
          </p>

          <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
            <div>
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("customer_name")}
              </dt>
              <dd className="mt-0.5 font-semibold text-foreground">
                {order.customer_name ?? t("customer_missing")}
              </dd>
            </div>
            <div>
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("customer_phone")}
              </dt>
              <dd
                data-testid="admin-order-phone"
                className="mt-0.5 font-semibold text-foreground"
              >
                {order.customer_phone === null
                  ? t("customer_missing")
                  : order.customer_phone}
              </dd>
            </div>
            <div className="sm:col-span-2">
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("customer_address")}
              </dt>
              <dd
                data-testid="admin-order-address"
                className="mt-0.5 break-words text-foreground"
              >
                {isMasked("delivery_address")
                  ? t("masked_value")
                  : (order.delivery_address ?? t("customer_missing"))}
              </dd>
            </div>
            <div className="sm:col-span-2">
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("customer_notes")}
              </dt>
              <dd
                data-testid="admin-order-notes"
                className="mt-0.5 break-words whitespace-pre-line text-foreground"
              >
                {isMasked("delivery_notes")
                  ? t("masked_value")
                  : (order.delivery_notes ?? t("customer_missing"))}
              </dd>
            </div>
          </dl>
        </section>

        <section
          aria-labelledby="admin-order-summary-title"
          className="border border-border bg-card p-4 sm:p-5"
        >
          <h2
            id="admin-order-summary-title"
            className="font-display text-2xl font-bold text-foreground"
          >
            {t("summary_title")}
          </h2>

          <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
            <div>
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {orderT("reference")}
              </dt>
              <dd className="mt-0.5 font-mono text-xs font-bold text-foreground">
                {order.reference}
              </dd>
            </div>
            <div>
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {orderT("restaurant")}
              </dt>
              <dd className="mt-0.5 font-semibold text-foreground">
                {order.restaurant.name}
              </dd>
            </div>
            <div>
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {orderT("fulfillment")}
              </dt>
              <dd className="mt-0.5 text-foreground">
                {order.fulfillment_type === "pickup"
                  ? orderT("fulfillment_pickup")
                  : orderT("fulfillment_delivery")}
              </dd>
            </div>
            <div>
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("payment_title")}
              </dt>
              <dd className="mt-0.5 text-foreground">
                {order.payment_method === "cash"
                  ? orderT("payment_cash")
                  : order.payment_method}
              </dd>
            </div>
            <div>
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("payment_status")}
              </dt>
              <dd className="mt-0.5 text-foreground">{paymentStatusLabel}</dd>
            </div>
            <div>
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("total")}
              </dt>
              <dd className="mt-0.5 font-semibold text-foreground">
                {formatPriceFcfa(order.total)}
              </dd>
            </div>
          </dl>

          {order.cancellation_reason === null &&
          !isMasked("cancellation_reason") ? null : (
            <p
              data-testid="admin-order-cancellation"
              className="mt-4 border-l-2 border-destructive pl-3 text-sm text-foreground"
            >
              <span className="font-semibold">
                {orderT("cancellation_reason")}{" "}
              </span>
              {isMasked("cancellation_reason")
                ? t("masked_value")
                : order.cancellation_reason}
            </p>
          )}
        </section>
      </div>

      <section
        aria-labelledby="admin-order-payments-title"
        data-testid="admin-order-payments"
        className="border border-border bg-card p-4 sm:p-5"
      >
        <h2
          id="admin-order-payments-title"
          className="font-display text-2xl font-bold text-foreground"
        >
          {t("payments_title")}
        </h2>
        <p className="mt-1 max-w-3xl text-sm leading-relaxed text-muted-foreground">
          {t("payments_intro")}
        </p>

        {refundNotice === null ? null : (
          <p
            role={refundNotice.kind === "error" ? "alert" : "status"}
            data-testid="admin-refund-notice"
            className={[
              "mt-4 border p-3 text-sm leading-relaxed",
              refundNotice.kind === "error"
                ? "border-destructive/40 bg-destructive/10 text-destructive"
                : "border-primary/40 bg-primary/5 text-foreground",
            ].join(" ")}
          >
            {refundNotice.text}
          </p>
        )}

        {order.payments.length === 0 ? (
          <p className="mt-4 text-sm text-muted-foreground">
            {t("payments_empty")}
          </p>
        ) : (
          <ul className="mt-4 flex flex-col gap-4">
            {order.payments.map((payment) => {
              const methodKey =
                payment.method === null
                  ? undefined
                  : METHOD_KEYS[payment.method as PaymentMethodKey];
              const paymentKey =
                PAYMENT_STATUS_KEYS[payment.status as PaymentStatusKey];
              const form = refundForms[payment.id] ?? {
                amount: "",
                reason: "",
              };

              return (
                <li
                  key={payment.id}
                  data-testid="admin-payment"
                  data-payment-id={payment.id}
                  className="border border-border bg-background p-4"
                >
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                      <p className="font-mono text-xs font-bold text-foreground">
                        {payment.reference}
                      </p>
                      <p className="mt-1 text-sm text-muted-foreground">
                        {methodKey === undefined
                          ? t("method_unknown")
                          : t(methodKey)}
                      </p>
                    </div>
                    <span
                      data-testid="admin-payment-status"
                      data-status={payment.status}
                      className="inline-flex min-h-8 items-center border border-border bg-muted px-3 text-xs font-bold text-foreground"
                    >
                      {paymentKey === undefined
                        ? payment.status
                        : t(paymentKey)}
                    </span>
                  </div>

                  <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-3">
                    <div>
                      <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                        {t("payment_amount")}
                      </dt>
                      <dd className="mt-0.5 font-semibold text-foreground">
                        {formatPriceFcfa(payment.amount)}
                      </dd>
                    </div>
                    <div>
                      <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                        {t("payment_paid_at")}
                      </dt>
                      <dd className="mt-0.5 text-foreground">
                        {payment.paid_at === null
                          ? t("customer_missing")
                          : formatDateTime(payment.paid_at, locale)}
                      </dd>
                    </div>
                    <div>
                      <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                        {t("refundable_amount")}
                      </dt>
                      <dd className="mt-0.5 font-semibold text-foreground">
                        {formatPriceFcfa(payment.refundable_amount)}
                      </dd>
                    </div>
                  </dl>

                  {payment.refunds.length === 0 ? null : (
                    <ul
                      data-testid="admin-refunds-list"
                      className="mt-3 flex flex-col border-t border-border"
                    >
                      {payment.refunds.map((refund) => {
                        const statusKey =
                          REFUND_STATUS_KEYS[
                            refund.status as RefundStatusKey
                          ];

                        return (
                          <li
                            key={refund.id}
                            data-testid="admin-refund"
                            data-refund-id={refund.id}
                            className="flex flex-col gap-2 border-b border-border py-3 last:border-b-0 sm:flex-row sm:items-start sm:justify-between"
                          >
                            <div className="min-w-0">
                              <p
                                data-testid="admin-refund-status"
                                data-status={refund.status}
                                className="text-sm font-bold text-foreground"
                              >
                                {statusKey === undefined
                                  ? refund.status
                                  : t(statusKey)}
                              </p>
                              <p className="mt-0.5 text-sm text-muted-foreground">
                                {formatPriceFcfa(refund.amount)} ·{" "}
                                {refund.channel === "automatic"
                                  ? t("refund_channel_automatic")
                                  : t("refund_channel_manual")}
                              </p>
                              <p className="mt-1 break-words text-sm text-foreground">
                                {t("refund_reason", { reason: refund.reason })}
                              </p>
                              {refund.provider_reference === null ? null : (
                                <p className="mt-0.5 break-all font-mono text-xs text-muted-foreground">
                                  {refund.provider_reference}
                                </p>
                              )}
                              {refund.failure_reason === null ? null : (
                                <p className="mt-0.5 text-xs text-destructive">
                                  {t("refund_failure", {
                                    reason: refund.failure_reason,
                                  })}
                                </p>
                              )}
                            </div>
                            {refund.status === "processing" ||
                            refund.status === "manual" ? (
                              <div className="flex flex-wrap gap-2">
                                <button
                                  type="button"
                                  data-testid="admin-refund-complete"
                                  disabled={refundPending !== null}
                                  onClick={() =>
                                    void handleRefundClosure(
                                      refund,
                                      "completed",
                                    )
                                  }
                                  className="inline-flex min-h-11 items-center border border-primary bg-primary px-3 text-xs font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70"
                                >
                                  {t("refund_mark_completed")}
                                </button>
                                <button
                                  type="button"
                                  data-testid="admin-refund-fail"
                                  disabled={refundPending !== null}
                                  onClick={() =>
                                    void handleRefundClosure(refund, "failed")
                                  }
                                  className="inline-flex min-h-11 items-center border border-destructive px-3 text-xs font-bold text-destructive focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70"
                                >
                                  {t("refund_mark_failed")}
                                </button>
                              </div>
                            ) : null}
                          </li>
                        );
                      })}
                    </ul>
                  )}

                  {payment.status === "approved" &&
                  payment.refundable_amount > 0 ? (
                    <form
                      data-testid="admin-refund-form"
                      className="mt-4 grid gap-3 border-t border-border pt-4 sm:grid-cols-2"
                      onSubmit={(event) => {
                        event.preventDefault();
                        void handleRefund(payment);
                      }}
                    >
                      <label className="flex flex-col gap-1 text-sm font-semibold text-foreground">
                        {t("refund_amount_label")}
                        <input
                          type="number"
                          min={1}
                          max={Math.floor(payment.refundable_amount / 100)}
                          step={1}
                          required
                          value={form.amount}
                          onChange={(event) => {
                            const amount = event.target.value;
                            setRefundForms((current) => ({
                              ...current,
                              [payment.id]: {
                                amount,
                                reason: form.reason,
                              },
                            }));
                          }}
                          className="min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                        />
                        <span className="text-xs font-normal text-muted-foreground">
                          {t("refund_amount_hint")}
                        </span>
                      </label>

                      <label className="flex flex-col gap-1 text-sm font-semibold text-foreground sm:col-span-2">
                        {t("refund_reason_label")}
                        <textarea
                          required
                          minLength={3}
                          maxLength={500}
                          rows={2}
                          value={form.reason}
                          onChange={(event) => {
                            const reason = event.target.value;
                            setRefundForms((current) => ({
                              ...current,
                              [payment.id]: {
                                amount: form.amount,
                                reason,
                              },
                            }));
                          }}
                          className="border border-border bg-background px-3 py-2 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                        />
                      </label>

                      <div className="sm:col-span-2">
                        <button
                          type="submit"
                          disabled={refundPending !== null}
                          className="inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70"
                        >
                          {refundPending === payment.id
                            ? t("refund_submitting")
                            : t("refund_submit")}
                        </button>
                      </div>
                    </form>
                  ) : null}
                </li>
              );
            })}
          </ul>
        )}
      </section>

      <section
        aria-labelledby="admin-order-items-title"
        className="border border-border bg-card p-4 sm:p-5"
      >
        <h2
          id="admin-order-items-title"
          className="font-display text-2xl font-bold text-foreground"
        >
          {orderT("items_title")}
        </h2>

        {order.items.length === 0 ? (
          <p className="mt-2 text-sm text-muted-foreground">
            {t("items_empty")}
          </p>
        ) : (
          <div className="mt-3 overflow-x-auto">
            <table className="w-full min-w-[34rem] border-collapse text-left text-sm">
              <caption className="sr-only">{orderT("items_title")}</caption>
              <thead>
                <tr className="border-b border-border bg-muted/60">
                  <th scope="col" className="px-3 py-2 font-bold">
                    {t("col_dish")}
                  </th>
                  <th scope="col" className="px-3 py-2 text-right font-bold">
                    {t("col_quantity")}
                  </th>
                  <th scope="col" className="px-3 py-2 text-right font-bold">
                    {t("col_unit_price")}
                  </th>
                  <th scope="col" className="px-3 py-2 text-right font-bold">
                    {t("col_line_total")}
                  </th>
                </tr>
              </thead>
              <tbody>
                {order.items.map((item) => (
                  <tr
                    key={`${item.dish_id}-${item.dish_name}`}
                    className="border-b border-border last:border-b-0"
                  >
                    <td className="px-3 py-2 break-words">{item.dish_name}</td>
                    <td className="px-3 py-2 text-right">{item.quantity}</td>
                    <td className="px-3 py-2 text-right">
                      {formatPriceFcfa(item.unit_price)}
                    </td>
                    <td className="px-3 py-2 text-right font-semibold">
                      {formatPriceFcfa(item.total_price)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}

        <dl className="mt-4 ml-auto flex max-w-xs flex-col gap-1 text-sm">
          <div className="flex justify-between gap-4">
            <dt className="text-muted-foreground">{t("subtotal")}</dt>
            <dd>{formatPriceFcfa(order.subtotal)}</dd>
          </div>
          <div className="flex justify-between gap-4">
            <dt className="text-muted-foreground">{t("delivery_fee")}</dt>
            <dd>{formatPriceFcfa(order.delivery_fee)}</dd>
          </div>
          <div className="flex justify-between gap-4 border-t border-border pt-1 font-bold">
            <dt>{t("total")}</dt>
            <dd>{formatPriceFcfa(order.total)}</dd>
          </div>
        </dl>
      </section>

      <section
        aria-labelledby="admin-order-timeline-title"
        className="border border-border bg-card p-4 sm:p-5"
      >
        <h2
          id="admin-order-timeline-title"
          className="font-display text-2xl font-bold text-foreground"
        >
          {orderT("timeline_title")}
        </h2>

        {order.timeline.length === 0 ? (
          <p className="mt-2 text-sm text-muted-foreground">
            {t("timeline_empty")}
          </p>
        ) : (
          <ol className="mt-3 flex flex-col border-t border-border">
            {order.timeline.map((entry, index) => (
              <li
                key={`${entry.status}-${entry.at}-${index}`}
                className="flex flex-wrap items-baseline justify-between gap-2 border-b border-border py-2 text-sm"
              >
                <span className="font-semibold text-foreground">
                  {entry.action === undefined
                    ? orderT(`status_${entry.status}`)
                    : orderT(`action_${entry.action}`)}
                </span>
                <span className="text-xs text-muted-foreground">
                  {formatDateTime(entry.at, locale)}
                </span>
              </li>
            ))}
          </ol>
        )}
      </section>
    </main>
  );
}
