"use client";

import { useState } from "react";
import Link from "next/link";
import { useTranslations } from "next-intl";
import type {
  AdminPlan,
  AdminRestaurant,
  RestaurantOnboardingStatus,
} from "@nudf/shared-types";
import { Button } from "@/components/ui/button";
import { assignRestaurantPlan } from "@/lib/admin-plans-client";
import { authErrorMessage, fieldErrors } from "@/lib/auth-client";
import { formatAddress, formatLongDate, formatPriceFcfa } from "@/lib/format";
import { ONBOARDING_STATUS_TONE } from "@/lib/onboarding-status";
import {
  approveRestaurant,
  rejectRestaurant,
  suspendRestaurant,
} from "@/lib/onboarding-client";

interface AdminRestaurantsScreenProps {
  locale: string;
  initial: AdminRestaurant[];
  plans: AdminPlan[];
}

type Filter = "all" | RestaurantOnboardingStatus;

interface DecisionForm {
  id: number;
  kind: "reject" | "suspend";
}


/**
 * Back-office de validation (ticket #60).
 *
 * L'admin approuve, refuse avec motif ou suspend une fiche. Chaque décision
 * met à jour la carte depuis la réponse API ; le serveur reste seul juge du
 * statut et de la visibilité publique.
 */
export function AdminRestaurantsScreen({
  locale,
  initial,
  plans,
}: AdminRestaurantsScreenProps): React.JSX.Element {
  const t = useTranslations("Admin");
  const statusLabels = useTranslations("Onboarding");
  const [restaurants, setRestaurants] = useState<AdminRestaurant[]>(initial);
  const [filter, setFilter] = useState<Filter>("pending");
  const [workingId, setWorkingId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [lastApproved, setLastApproved] = useState<AdminRestaurant | null>(null);
  const [form, setForm] = useState<DecisionForm | null>(null);
  const [reason, setReason] = useState("");
  const [reasonError, setReasonError] = useState<string | null>(null);
  const activePlans = plans.filter((plan) => plan.is_active);
  const planFor = (restaurant: AdminRestaurant): string => {
    const current = restaurant.plan?.code;

    if (current !== undefined && activePlans.some((plan) => plan.code === current)) {
      return current;
    }

    return activePlans[0]?.code ?? "";
  };
  const [planChoices, setPlanChoices] = useState<Record<number, string>>(() =>
    Object.fromEntries(
      initial.map((restaurant) => [restaurant.id, planFor(restaurant)]),
    ),
  );
  const [workingPlanId, setWorkingPlanId] = useState<number | null>(null);
  const [planNotice, setPlanNotice] = useState<{ id: number; name: string } | null>(
    null,
  );
  const [planError, setPlanError] = useState<{
    id: number;
    message: string;
  } | null>(null);

  const visible =
    filter === "all"
      ? restaurants
      : restaurants.filter((item) => item.onboarding_status === filter);

  function replace(updated: AdminRestaurant): void {
    setRestaurants((current) =>
      current.map((item) =>
        item.id === updated.id
          ? { ...updated, plan: updated.plan ?? item.plan }
          : item,
      ),
    );
  }

  async function handleApprove(id: number): Promise<void> {
    if (workingId !== null) {
      return;
    }

    setWorkingId(id);
    setError(null);

    try {
      const result = await approveRestaurant(id);
      replace(result.restaurant);
      setLastApproved(result.restaurant);
    } catch (caught) {
      setError(authErrorMessage(caught, t("error")));
    } finally {
      setWorkingId(null);
    }
  }

  async function handleDecision(): Promise<void> {
    if (form === null || workingId !== null) {
      return;
    }

    const value = reason.trim();

    if (value.length < 3) {
      setReasonError(t("reason_required"));
      return;
    }

    setWorkingId(form.id);
    setError(null);
    setReasonError(null);

    try {
      const result =
        form.kind === "reject"
          ? await rejectRestaurant(form.id, value)
          : await suspendRestaurant(form.id, value);

      replace(result.restaurant);
      setForm(null);
      setReason("");
      setLastApproved((current) =>
        current?.id === result.restaurant.id ? null : current,
      );
    } catch (caught) {
      const fields = fieldErrors(caught);
      setReasonError(fields.reason?.[0] ?? null);
      setError(authErrorMessage(caught, t("error")));
    } finally {
      setWorkingId(null);
    }
  }

  async function handleAssignPlan(id: number): Promise<void> {
    const code = planChoices[id] ?? "";

    if (workingPlanId !== null || code === "") {
      return;
    }

    setWorkingPlanId(id);
    setPlanError(null);
    setPlanNotice(null);

    try {
      const subscription = await assignRestaurantPlan(id, code);
      setRestaurants((current) =>
        current.map((item) =>
          item.id === id
            ? {
                ...item,
                plan: {
                  code: subscription.plan.code,
                  name: subscription.plan.name,
                  is_free: subscription.plan.is_free,
                },
              }
            : item,
        ),
      );
      setPlanChoices((current) => ({
        ...current,
        [id]: subscription.plan.code,
      }));
      setPlanNotice({ id, name: subscription.plan.name });
    } catch (caught) {
      setPlanError({
        id,
        message: authErrorMessage(caught, t("plan_assign_error")),
      });
    } finally {
      setWorkingPlanId(null);
    }
  }

  return (
    <main className="container flex flex-col gap-6 py-8 md:py-12">
      <header className="flex flex-col gap-2">
        <p className="text-xs font-bold uppercase tracking-[0.16em] text-secondary">
          {t("eyebrow")}
        </p>
        <h1 className="font-display text-3xl font-extrabold leading-tight text-foreground sm:text-4xl">
          {t("title")}
        </h1>
        <p className="max-w-2xl text-sm leading-relaxed text-muted-foreground">
          {t("intro")}
        </p>
      </header>

      <div
        role="group"
        aria-label={t("filter_label")}
        className="flex flex-wrap gap-2"
      >
        {(
          [
            ["pending", t("filter_pending")],
            ["all", t("filter_all")],
            ["approved", t("filter_approved")],
            ["rejected", t("filter_rejected")],
            ["suspended", t("filter_suspended")],
          ] as const
        ).map(([value, label]) => (
          <button
            key={value}
            type="button"
            aria-pressed={filter === value}
            onClick={() => setFilter(value)}
            className={[
              "inline-flex min-h-11 items-center border px-3 text-sm font-semibold",
              filter === value
                ? "border-primary bg-primary text-primary-foreground"
                : "border-border bg-background text-foreground hover:bg-accent/20",
            ].join(" ")}
          >
            {label}
          </button>
        ))}
      </div>

      {error === null ? null : (
        <p
          role="alert"
          data-testid="admin-error"
          className="border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
        >
          {error}
        </p>
      )}

      {lastApproved === null ? null : (
        <div
          role="status"
          className="flex flex-wrap items-center gap-3 border border-primary bg-primary/5 p-3 text-sm text-foreground"
        >
          <span>{t("approved_notice", { name: lastApproved.name })}</span>
          {lastApproved.is_active ? (
            <Link
              href={`/${locale}/restaurants/${lastApproved.slug}`}
              className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
            >
              {t("public_link")}
            </Link>
          ) : null}
        </div>
      )}

      {visible.length === 0 ? (
        <p className="border border-border bg-card p-6 text-sm text-muted-foreground">
          {t("empty")}
        </p>
      ) : (
        <ul className="flex flex-col gap-4">
          {visible.map((restaurant) => {
            const busy = workingId === restaurant.id;
            const submitted = formatLongDate(restaurant.created_at, locale);
            const isPublic =
              restaurant.onboarding_status === "approved" && restaurant.is_active;

            return (
              <li
                key={restaurant.id}
                data-testid="admin-restaurant"
                className="border border-border bg-card p-4 sm:p-5"
              >
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div>
                    <h2 className="font-display text-2xl font-bold text-foreground">
                      {restaurant.name}
                    </h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                      {[restaurant.cuisine_type, restaurant.city]
                        .filter(
                          (part): part is string =>
                            part !== null && part.trim() !== "",
                        )
                        .join(" · ")}
                    </p>
                  </div>
                  <span
                    className={`inline-flex border px-2 py-1 text-xs font-bold ${ONBOARDING_STATUS_TONE[restaurant.onboarding_status]}`}
                  >
                    {statusLabels(`status_${restaurant.onboarding_status}`)}
                  </span>
                </div>

                <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                  <div>
                    <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                      {t("owner")}
                    </dt>
                    <dd className="mt-0.5 font-semibold text-foreground">
                      {restaurant.owner?.name ?? t("owner_missing")}
                    </dd>
                    {restaurant.owner?.email === null ||
                    restaurant.owner?.email === undefined ? null : (
                      <dd className="text-muted-foreground">
                        <a
                          className="underline-offset-4 hover:underline"
                          href={`mailto:${restaurant.owner.email}`}
                        >
                          {restaurant.owner.email}
                        </a>
                      </dd>
                    )}
                    {restaurant.owner?.phone === null ||
                    restaurant.owner?.phone === undefined ? null : (
                      <dd className="text-muted-foreground">
                        <a
                          className="underline-offset-4 hover:underline"
                          href={`tel:${restaurant.owner.phone}`}
                        >
                          {restaurant.owner.phone}
                        </a>
                      </dd>
                    )}
                  </div>
                  <div>
                    <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                      {t("restaurant_contact")}
                    </dt>
                    {restaurant.phone === null ? null : (
                      <dd className="mt-0.5 text-foreground">
                        <a
                          className="underline-offset-4 hover:underline"
                          href={`tel:${restaurant.phone}`}
                        >
                          {restaurant.phone}
                        </a>
                      </dd>
                    )}
                    {restaurant.email === null ? null : (
                      <dd className="text-foreground">
                        <a
                          className="underline-offset-4 hover:underline"
                          href={`mailto:${restaurant.email}`}
                        >
                          {restaurant.email}
                        </a>
                      </dd>
                    )}
                    {restaurant.phone === null && restaurant.email === null ? (
                      <dd className="mt-0.5 text-foreground">
                        {t("owner_missing")}
                      </dd>
                    ) : null}
                  </div>
                  <div>
                    <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                      {t("address")}
                    </dt>
                    <dd className="mt-0.5 text-foreground">
                      {formatAddress(restaurant.address, restaurant.city) ||
                        t("owner_missing")}
                    </dd>
                    {submitted === "" ? null : (
                      <dd className="mt-1 text-xs text-muted-foreground">
                        {t("submitted", { date: submitted })}
                      </dd>
                    )}
                  </div>
                </dl>

                {restaurant.description === null ||
                restaurant.description.trim() === "" ? null : (
                  <p className="mt-3 max-w-3xl whitespace-pre-line text-sm leading-relaxed text-muted-foreground">
                    {restaurant.description}
                  </p>
                )}

                {restaurant.onboarding_reason === null ||
                restaurant.onboarding_reason.trim() === "" ? null : (
                  <p className="mt-3 border-l-2 border-destructive pl-3 text-sm text-foreground">
                    <span className="font-semibold">{t("reason_current")} </span>
                    {restaurant.onboarding_reason}
                  </p>
                )}

                <div
                  data-testid="admin-plan-assignment"
                  className="mt-4 border border-border bg-background p-3"
                >
                  <div className="flex flex-wrap items-baseline justify-between gap-2">
                    <p className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                      {t("plan_current")}
                    </p>
                    <p
                      data-testid="admin-plan-current"
                      className="text-sm font-semibold text-foreground"
                    >
                      {restaurant.plan?.name ?? t("plan_default")}
                    </p>
                  </div>
                  <label
                    htmlFor={`plan-choice-${restaurant.id}`}
                    className="mt-3 block text-sm font-semibold text-foreground"
                  >
                    {t("plan_label")}
                  </label>
                  <p className="mt-1 text-xs text-muted-foreground">
                    {t("plan_hint")}
                  </p>
                  <div className="mt-2 flex flex-wrap items-center gap-2">
                    <select
                      id={`plan-choice-${restaurant.id}`}
                      value={planChoices[restaurant.id] ?? planFor(restaurant)}
                      onChange={(event) =>
                        setPlanChoices((current) => ({
                          ...current,
                          [restaurant.id]: event.target.value,
                        }))
                      }
                      disabled={workingPlanId !== null || workingId !== null}
                      className="min-h-11 border border-input bg-background px-3 text-base text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                      {activePlans.map((plan) => (
                        <option key={plan.code} value={plan.code}>
                          {plan.name} ({formatPriceFcfa(plan.price)})
                        </option>
                      ))}
                    </select>
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      className="min-h-11"
                      disabled={
                        activePlans.length === 0 ||
                        workingPlanId !== null ||
                        workingId !== null
                      }
                      onClick={() => void handleAssignPlan(restaurant.id)}
                    >
                      {workingPlanId === restaurant.id
                        ? t("plan_assigning")
                        : t("plan_assign")}
                    </Button>
                  </div>
                  {planNotice?.id === restaurant.id ? (
                    <p
                      role="status"
                      data-testid="admin-plan-notice"
                      className="mt-2 text-sm font-semibold text-primary"
                    >
                      {t("plan_assign_success", { name: planNotice.name })}
                    </p>
                  ) : null}
                  {planError?.id === restaurant.id ? (
                    <p role="alert" className="mt-2 text-sm text-destructive">
                      {planError.message}
                    </p>
                  ) : null}
                </div>

                <div className="mt-4 flex flex-wrap items-center gap-2">
                  {restaurant.onboarding_status !== "approved" ? (
                    <Button
                      type="button"
                      size="sm"
                      className="min-h-11"
                      disabled={busy}
                      onClick={() => void handleApprove(restaurant.id)}
                    >
                      {busy ? t("approving") : t("approve")}
                    </Button>
                  ) : null}

                  {restaurant.onboarding_status === "pending" ? (
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      className="min-h-11"
                      disabled={busy}
                      onClick={() => {
                        setForm({ id: restaurant.id, kind: "reject" });
                        setReason("");
                        setReasonError(null);
                      }}
                    >
                      {t("reject")}
                    </Button>
                  ) : null}

                  {restaurant.onboarding_status === "approved" ? (
                    <Button
                      type="button"
                      variant="destructive"
                      size="sm"
                      className="min-h-11"
                      disabled={busy}
                      onClick={() => {
                        setForm({ id: restaurant.id, kind: "suspend" });
                        setReason("");
                        setReasonError(null);
                      }}
                    >
                      {t("suspend")}
                    </Button>
                  ) : null}

                  {isPublic ? (
                    <Link
                      href={`/${locale}/restaurants/${restaurant.slug}`}
                      className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline-offset-4 hover:underline"
                    >
                      {t("public_link")}
                    </Link>
                  ) : null}
                </div>

                {form?.id === restaurant.id ? (
                  <div className="mt-4 border border-border bg-background p-3">
                    <label
                      htmlFor={`decision-reason-${restaurant.id}`}
                      className="block text-sm font-semibold text-foreground"
                    >
                      {form.kind === "reject"
                        ? t("reason_label_reject")
                        : t("reason_label_suspend")}
                    </label>
                    <p className="mt-1 text-xs text-muted-foreground">
                      {t("reason_hint")}
                    </p>
                    <textarea
                      id={`decision-reason-${restaurant.id}`}
                      value={reason}
                      onChange={(event) => setReason(event.target.value)}
                      rows={3}
                      maxLength={500}
                      className="mt-2 min-h-20 w-full border border-input bg-background px-3 py-2 text-base text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                      placeholder={t("reason_placeholder")}
                    />
                    {reasonError === null ? null : (
                      <p role="alert" className="mt-1 text-sm text-destructive">
                        {reasonError}
                      </p>
                    )}
                    <div className="mt-2 flex flex-wrap gap-2">
                      <Button
                        type="button"
                        size="sm"
                        className="min-h-11"
                        disabled={busy}
                        onClick={() => void handleDecision()}
                      >
                        {busy
                          ? t("saving")
                          : form.kind === "reject"
                            ? t("confirm_reject")
                            : t("confirm_suspend")}
                      </Button>
                      <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="min-h-11"
                        disabled={busy}
                        onClick={() => {
                          setForm(null);
                          setReason("");
                          setReasonError(null);
                        }}
                      >
                        {t("cancel")}
                      </Button>
                    </div>
                  </div>
                ) : null}
              </li>
            );
          })}
        </ul>
      )}
    </main>
  );
}
