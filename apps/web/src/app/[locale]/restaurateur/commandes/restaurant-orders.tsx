"use client";

import { useState } from "react";
import { Check, ChefHat, CircleCheck, XCircle } from "lucide-react";
import { useTranslations } from "next-intl";
import type {
  OrderStatus,
  RestaurantOrder,
  TransitionOrderPayload,
} from "@nudf/shared-types";
import { Button } from "@/components/ui/button";
import { formatDateTime, formatPriceFcfa } from "@/lib/format";
import { orderErrorMessage } from "@/lib/order-client";
import {
  acceptRestaurantOrder,
  cancelRestaurantOrder,
  rejectRestaurantOrder,
  transitionRestaurantOrder,
} from "@/lib/restaurant-orders-client";

type Filter = "all" | OrderStatus;

type Notice = { kind: "success" | "error"; text: string };

interface ReasonForm {
  orderId: number;
  kind: "reject" | "cancel";
}

const FILTERS: Filter[] = [
  "all",
  "pending",
  "confirmed",
  "preparing",
  "ready",
  "delivered",
  "cancelled",
];

const STATUS_CLASS: Record<OrderStatus, string> = {
  pending: "border-accent bg-accent/20 text-foreground",
  confirmed: "border-primary/50 bg-primary/10 text-primary",
  preparing: "border-primary/50 bg-primary/10 text-primary",
  ready: "border-primary bg-primary/15 text-primary",
  delivered: "border-border bg-muted text-muted-foreground",
  cancelled: "border-destructive/40 bg-destructive/10 text-destructive",
};

/**
 * Gestion des commandes du restaurant connecté (ticket #73).
 *
 * La liste vient du serveur (session Sanctum) ; les actions mettent à jour
 * l'état local avec la réponse canonique. Le serveur reste seul juge des
 * transitions et du périmètre : aucune commande d'un autre restaurant n'est
 * affichable ici.
 */
export function RestaurantOrders({
  locale,
  initialOrders,
}: {
  locale: string;
  initialOrders: RestaurantOrder[];
}): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const orderT = useTranslations("Order");
  const [orders, setOrders] = useState(initialOrders);
  const [filter, setFilter] = useState<Filter>("all");
  const [pendingId, setPendingId] = useState<number | null>(null);
  const [reasonForm, setReasonForm] = useState<ReasonForm | null>(null);
  const [reasonDraft, setReasonDraft] = useState("");
  const [notice, setNotice] = useState<Notice | null>(null);

  const filtered =
    filter === "all"
      ? orders
      : orders.filter((order) => order.status === filter);

  function replaceOrder(updated: RestaurantOrder): void {
    setOrders((current) =>
      current.map((order) => (order.id === updated.id ? updated : order)),
    );
  }

  async function runAction(
    order: RestaurantOrder,
    action: () => Promise<RestaurantOrder>,
  ): Promise<void> {
    if (pendingId !== null) {
      return;
    }

    setPendingId(order.id);
    setNotice(null);

    try {
      replaceOrder(await action());
      setNotice({ kind: "success", text: t("orders_action_success") });
      setReasonForm(null);
      setReasonDraft("");
    } catch (exception: unknown) {
      setNotice({
        kind: "error",
        text: orderErrorMessage(exception, t("orders_action_error")),
      });
    } finally {
      setPendingId(null);
    }
  }

  function transition(
    order: RestaurantOrder,
    status: TransitionOrderPayload["status"],
  ): Promise<void> {
    return runAction(order, () => transitionRestaurantOrder(order.id, status));
  }

  function submitReason(
    event: React.FormEvent<HTMLFormElement>,
    order: RestaurantOrder,
    kind: ReasonForm["kind"],
  ): void {
    event.preventDefault();

    const reason = reasonDraft.trim();

    if (reason.length < 3) {
      setNotice({ kind: "error", text: t("orders_reason_required") });
      return;
    }

    void runAction(order, () =>
      kind === "reject"
        ? rejectRestaurantOrder(order.id, reason)
        : cancelRestaurantOrder(order.id, reason),
    );
  }

  return (
    <div className="flex flex-col gap-5">
      {notice === null ? null : (
        <p
          role={notice.kind === "error" ? "alert" : "status"}
          data-testid="restaurant-orders-notice"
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

      <div
        role="group"
        aria-label={t("orders_filter_label")}
        className="flex flex-wrap gap-2"
      >
        {FILTERS.map((entry) => {
          const count =
            entry === "all"
              ? orders.length
              : orders.filter((order) => order.status === entry).length;
          const selected = filter === entry;

          return (
            <button
              key={entry}
              type="button"
              aria-pressed={selected}
              onClick={() => setFilter(entry)}
              className={[
                "inline-flex min-h-11 items-center gap-2 border px-3 text-sm font-bold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2",
                selected
                  ? "border-primary bg-primary text-primary-foreground"
                  : "border-border bg-background text-foreground",
              ].join(" ")}
            >
              {entry === "all"
                ? t("orders_filter_all")
                : orderT(`status_${entry}`)}
              <span
                data-testid={`restaurant-orders-count-${entry}`}
                className={[
                  "inline-flex min-w-6 items-center justify-center border px-1 text-xs tabular-nums",
                  selected ? "border-primary-foreground/40" : "border-border",
                ].join(" ")}
              >
                {count}
              </span>
            </button>
          );
        })}
      </div>

      {filtered.length === 0 ? (
        <p
          data-testid="restaurant-orders-empty"
          className="border border-border bg-card p-5 text-sm leading-relaxed text-muted-foreground"
        >
          {t("orders_empty")}
        </p>
      ) : (
        <ul className="flex flex-col gap-4">
          {filtered.map((order) => {
            const busy = pendingId === order.id;
            const customerName =
              order.customer_name ?? t("orders_anonymous_customer");
            const isPickup = order.fulfillment_type === "pickup";

            return (
              <li
                key={order.id}
                data-testid="restaurant-order-card"
                data-order-id={order.id}
                className="border border-border bg-card p-4 sm:p-5"
              >
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div className="min-w-0">
                    <p className="font-mono text-xs font-bold text-muted-foreground">
                      {order.reference}
                    </p>
                    <p className="mt-1 text-xs text-muted-foreground">
                      {t("orders_created", {
                        date: formatDateTime(order.created_at, locale),
                      })}
                    </p>
                  </div>
                  <span
                    data-testid="restaurant-order-status"
                    className={[
                      "inline-flex min-h-8 items-center border px-3 text-xs font-bold",
                      STATUS_CLASS[order.status],
                    ].join(" ")}
                  >
                    {orderT(`status_${order.status}`)}
                  </span>
                </div>

                <dl className="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                  <div>
                    <dt className="text-muted-foreground">
                      {t("orders_client")}
                    </dt>
                    <dd className="font-semibold">{customerName}</dd>
                  </div>
                  <div>
                    <dt className="text-muted-foreground">
                      {t("orders_phone")}
                    </dt>
                    <dd className="font-semibold">
                      {order.customer_phone === null ? (
                        t("orders_phone_missing")
                      ) : (
                        <a
                          href={`tel:${order.customer_phone}`}
                          className="underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                        >
                          {order.customer_phone}
                        </a>
                      )}
                    </dd>
                  </div>
                  <div>
                    <dt className="text-muted-foreground">
                      {t("orders_fulfillment")}
                    </dt>
                    <dd className="font-semibold">
                      {isPickup
                        ? orderT("fulfillment_pickup")
                        : orderT("fulfillment_delivery")}
                    </dd>
                  </div>
                  <div>
                    <dt className="text-muted-foreground">
                      {t("orders_total")}
                    </dt>
                    <dd className="font-semibold">
                      {formatPriceFcfa(order.total)}
                    </dd>
                  </div>
                  {order.delivery_address === null ? null : (
                    <div className="sm:col-span-2">
                      <dt className="text-muted-foreground">
                        {t("orders_address")}
                      </dt>
                      <dd className="break-words font-medium">
                        {order.delivery_address}
                      </dd>
                    </div>
                  )}
                  {order.delivery_notes === null ? null : (
                    <div className="sm:col-span-2">
                      <dt className="text-muted-foreground">
                        {t("orders_notes")}
                      </dt>
                      <dd className="break-words font-medium">
                        {order.delivery_notes}
                      </dd>
                    </div>
                  )}
                  {order.cancellation_reason === null ? null : (
                    <div className="sm:col-span-2">
                      <dt className="text-muted-foreground">
                        {orderT("cancellation_reason")}
                      </dt>
                      <dd className="break-words font-medium text-destructive">
                        {order.cancellation_reason}
                      </dd>
                    </div>
                  )}
                </dl>

                <ul className="mt-3 flex flex-col border-t border-border">
                  {order.items.map((item) => (
                    <li
                      key={`${item.dish_id}-${item.dish_name}`}
                      className="flex items-start justify-between gap-4 border-b border-border py-2 text-sm"
                    >
                      <span className="min-w-0 break-words">
                        {item.quantity} x {item.dish_name}
                      </span>
                      <span className="shrink-0 font-semibold">
                        {formatPriceFcfa(item.total_price)}
                      </span>
                    </li>
                  ))}
                </ul>

                <div className="mt-4 flex flex-wrap gap-2">
                  {order.status === "pending" ? (
                    <>
                      <Button
                        type="button"
                        className="min-h-11"
                        disabled={busy}
                        onClick={() =>
                          void runAction(order, () =>
                            acceptRestaurantOrder(order.id),
                          )
                        }
                        data-testid="restaurant-order-accept"
                      >
                        <Check size={16} aria-hidden="true" />
                        {t("orders_accept")}
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        disabled={busy}
                        onClick={() => {
                          setReasonForm({ orderId: order.id, kind: "reject" });
                          setReasonDraft("");
                          setNotice(null);
                        }}
                        data-testid="restaurant-order-reject"
                      >
                        <XCircle size={16} aria-hidden="true" />
                        {t("orders_reject")}
                      </Button>
                    </>
                  ) : null}

                  {order.status === "confirmed" ? (
                    <Button
                      type="button"
                      className="min-h-11"
                      disabled={busy}
                      onClick={() => void transition(order, "preparing")}
                      data-testid="restaurant-order-preparing"
                    >
                      <ChefHat size={16} aria-hidden="true" />
                      {t("orders_mark_preparing")}
                    </Button>
                  ) : null}

                  {order.status === "preparing" ? (
                    <Button
                      type="button"
                      className="min-h-11"
                      disabled={busy}
                      onClick={() => void transition(order, "ready")}
                      data-testid="restaurant-order-ready"
                    >
                      <CircleCheck size={16} aria-hidden="true" />
                      {t("orders_mark_ready")}
                    </Button>
                  ) : null}

                  {order.status === "ready" ? (
                    <Button
                      type="button"
                      className="min-h-11"
                      disabled={busy}
                      onClick={() => void transition(order, "delivered")}
                      data-testid="restaurant-order-delivered"
                    >
                      <Check size={16} aria-hidden="true" />
                      {t("orders_mark_delivered")}
                    </Button>
                  ) : null}

                  {["confirmed", "preparing", "ready"].includes(order.status) ? (
                    <Button
                      type="button"
                      variant="outline"
                      className="min-h-11"
                      disabled={busy}
                      onClick={() => {
                        setReasonForm({ orderId: order.id, kind: "cancel" });
                        setReasonDraft("");
                        setNotice(null);
                      }}
                      data-testid="restaurant-order-cancel"
                    >
                      <XCircle size={16} aria-hidden="true" />
                      {t("orders_cancel")}
                    </Button>
                  ) : null}
                </div>

                {reasonForm?.orderId === order.id ? (
                  <form
                    onSubmit={(event) =>
                      submitReason(event, order, reasonForm.kind)
                    }
                    className="mt-4 border-t border-border pt-4"
                  >
                    <label
                      htmlFor={`order-reason-${order.id}`}
                      className="block text-sm font-semibold"
                    >
                      {reasonForm.kind === "reject"
                        ? t("orders_reject_reason")
                        : t("orders_cancel_reason")}
                    </label>
                    <p className="mt-1 text-xs text-muted-foreground">
                      {t("orders_reason_hint")}
                    </p>
                    <textarea
                      id={`order-reason-${order.id}`}
                      value={reasonDraft}
                      onChange={(event) => setReasonDraft(event.target.value)}
                      maxLength={500}
                      rows={2}
                      required
                      className="mt-2 w-full border border-border bg-background p-2 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                    />
                    <div className="mt-2 flex flex-wrap gap-2">
                      <Button
                        type="submit"
                        variant="outline"
                        className="min-h-11"
                        disabled={busy}
                      >
                        {t("orders_submit_reason")}
                      </Button>
                      <Button
                        type="button"
                        variant="ghost"
                        className="min-h-11"
                        disabled={busy}
                        onClick={() => {
                          setReasonForm(null);
                          setReasonDraft("");
                        }}
                      >
                        {t("orders_cancel_form")}
                      </Button>
                    </div>
                  </form>
                ) : null}
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
