"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import type {
  AdminOrderRestaurantOption,
  Settlement,
} from "@nudf/shared-types";
import { recordSettlement } from "@/lib/admin-settlements-client";
import { formatDateTime, formatPriceFcfa } from "@/lib/format";
import { orderErrorMessage } from "@/lib/order-client";

interface SettlementPanelProps {
  locale: string;
  restaurants: AdminOrderRestaurantOption[];
  initial: Settlement[];
}

type Notice = { kind: "success" | "error"; text: string };

function isoDate(date: Date): string {
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");

  return `${date.getFullYear()}-${month}-${day}`;
}

/**
 * Formulaire et liste des reversements (ticket #84).
 *
 * Le montant n'est jamais saisi : le serveur calcule brut, frais et net. Un
 * paiement déjà reversé est exclu par son `settlement_id`.
 */
export function SettlementPanel({
  locale,
  restaurants,
  initial,
}: SettlementPanelProps): React.JSX.Element {
  const t = useTranslations("AdminSettlements");
  const now = new Date();
  const [settlements, setSettlements] = useState(initial);
  const [restaurantId, setRestaurantId] = useState("");
  const [periodStart, setPeriodStart] = useState(
    isoDate(new Date(now.getFullYear(), now.getMonth(), 1)),
  );
  const [periodEnd, setPeriodEnd] = useState(isoDate(now));
  const [notes, setNotes] = useState("");
  const [pending, setPending] = useState(false);
  const [notice, setNotice] = useState<Notice | null>(null);

  async function handleSubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (pending) {
      return;
    }

    const id = Number(restaurantId);

    if (
      !Number.isInteger(id) ||
      id < 1 ||
      periodStart === "" ||
      periodEnd === "" ||
      periodStart > periodEnd
    ) {
      setNotice({ kind: "error", text: t("validation") });
      return;
    }

    setPending(true);
    setNotice(null);

    try {
      const settlement = await recordSettlement({
        restaurant_id: id,
        period_start: periodStart,
        period_end: periodEnd,
        notes: notes.trim() === "" ? null : notes.trim(),
      });

      setSettlements((current) => [settlement, ...current]);
      setNotes("");
      setNotice({ kind: "success", text: t("success") });
    } catch (error: unknown) {
      setNotice({
        kind: "error",
        text: orderErrorMessage(error, t("error")),
      });
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="flex flex-col gap-6">
      <form
        data-testid="settlement-form"
        onSubmit={(event) => void handleSubmit(event)}
        aria-labelledby="settlement-form-title"
        className="border border-border bg-card p-4 sm:p-5"
      >
        <h2
          id="settlement-form-title"
          className="font-display text-xl font-bold text-foreground"
        >
          {t("form_title")}
        </h2>
        <p className="mt-1 max-w-3xl text-sm leading-relaxed text-muted-foreground">
          {t("form_hint")}
        </p>

        {notice === null ? null : (
          <p
            role={notice.kind === "error" ? "alert" : "status"}
            data-testid="settlement-notice"
            className={[
              "mt-4 border p-3 text-sm leading-relaxed",
              notice.kind === "error"
                ? "border-destructive/40 bg-destructive/10 text-destructive"
                : "border-primary/40 bg-primary/5 text-foreground",
            ].join(" ")}
          >
            {notice.text}
          </p>
        )}

        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <label className="flex flex-col gap-1 text-sm font-semibold text-foreground">
            {t("restaurant_label")}
            <select
              required
              value={restaurantId}
              onChange={(event) => setRestaurantId(event.target.value)}
              className="min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              <option value="">-</option>
              {restaurants.map((restaurant) => (
                <option key={restaurant.id} value={restaurant.id}>
                  {restaurant.name}
                </option>
              ))}
            </select>
          </label>

          <label className="flex flex-col gap-1 text-sm font-semibold text-foreground">
            {t("period_start_label")}
            <input
              type="date"
              required
              value={periodStart}
              onChange={(event) => setPeriodStart(event.target.value)}
              className="min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            />
          </label>

          <label className="flex flex-col gap-1 text-sm font-semibold text-foreground">
            {t("period_end_label")}
            <input
              type="date"
              required
              value={periodEnd}
              onChange={(event) => setPeriodEnd(event.target.value)}
              className="min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            />
          </label>

          <label className="flex flex-col gap-1 text-sm font-semibold text-foreground lg:col-span-2">
            {t("notes_label")}
            <input
              type="text"
              maxLength={500}
              value={notes}
              onChange={(event) => setNotes(event.target.value)}
              className="min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            />
            <span className="text-xs font-normal text-muted-foreground">
              {t("notes_hint")}
            </span>
          </label>

          <div className="flex items-end">
            <button
              type="submit"
              disabled={pending}
              className="inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-wait disabled:opacity-70"
            >
              {pending ? t("submitting") : t("submit")}
            </button>
          </div>
        </div>
      </form>

      <section
        aria-labelledby="settlement-list-title"
        className="border border-border bg-card p-4 sm:p-5"
      >
        <h2
          id="settlement-list-title"
          className="font-display text-xl font-bold text-foreground"
        >
          {t("list_title")}
        </h2>

        {settlements.length === 0 ? (
          <p className="mt-3 text-sm text-muted-foreground">{t("list_empty")}</p>
        ) : (
          <div className="mt-4 overflow-x-auto">
            <table className="w-full min-w-[52rem] border-collapse text-left text-sm">
              <caption className="sr-only">{t("list_title")}</caption>
              <thead>
                <tr className="border-b border-border bg-muted/60">
                  <th scope="col" className="px-3 py-2 font-bold">
                    {t("reference")}
                  </th>
                  <th scope="col" className="px-3 py-2 font-bold">
                    {t("restaurant")}
                  </th>
                  <th scope="col" className="px-3 py-2 font-bold">
                    {t("period")}
                  </th>
                  <th scope="col" className="px-3 py-2 text-right font-bold">
                    {t("payments")}
                  </th>
                  <th scope="col" className="px-3 py-2 text-right font-bold">
                    {t("gross")}
                  </th>
                  <th scope="col" className="px-3 py-2 text-right font-bold">
                    {t("fees")}
                  </th>
                  <th scope="col" className="px-3 py-2 text-right font-bold">
                    {t("net")}
                  </th>
                </tr>
              </thead>
              <tbody>
                {settlements.map((settlement) => (
                  <tr
                    key={settlement.id}
                    data-testid="settlement-row"
                    data-settlement-id={settlement.id}
                    className="border-b border-border last:border-b-0"
                  >
                    <td className="px-3 py-3">
                      <p className="font-mono text-xs font-bold text-foreground">
                        {settlement.reference}
                      </p>
                      {settlement.recorded_at === null ? null : (
                        <p className="mt-0.5 text-xs text-muted-foreground">
                          {t("recorded_at", {
                            date: formatDateTime(settlement.recorded_at, locale),
                          })}
                        </p>
                      )}
                    </td>
                    <td className="px-3 py-3">{settlement.restaurant.name}</td>
                    <td className="whitespace-nowrap px-3 py-3 text-muted-foreground">
                      {settlement.period_start} → {settlement.period_end}
                    </td>
                    <td className="px-3 py-3 text-right">
                      {settlement.payment_count}
                    </td>
                    <td className="whitespace-nowrap px-3 py-3 text-right">
                      {formatPriceFcfa(settlement.gross_amount)}
                    </td>
                    <td className="whitespace-nowrap px-3 py-3 text-right">
                      {formatPriceFcfa(settlement.fee_amount)}
                    </td>
                    <td className="whitespace-nowrap px-3 py-3 text-right font-semibold">
                      {formatPriceFcfa(settlement.net_amount)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </div>
  );
}
