"use client";

import { useState } from "react";
import { ArrowUpRight, Check, RefreshCw, X } from "lucide-react";
import { useTranslations } from "next-intl";
import {
  type RestaurateurDish,
  type RestaurateurMenuCategory,
  type RestaurateurScreenResponse,
} from "@nudf/shared-types";
import {
  confirmMenu,
  toggleDishAvailability,
} from "@/lib/restaurateur-actions";
import { FreshnessMeter } from "@/components/freshness-badge";
import {
  formatCount,
  formatPriceFcfa,
  formatVerificationDate,
} from "@/lib/format";
import { cn } from "@/lib/utils";

type ConfirmState = "idle" | "pending" | "success" | "error";

interface RestaurateurScreenProps {
  locale: string;
  screen: RestaurateurScreenResponse;
}

/**
 * Écran restaurateur mobile-first (#34) : deux totaux, confirmation du menu et
 * bascule de disponibilité par plat. Aucun compte, aucun dashboard.
 *
 * Les écritures ne sont jamais optimistes : un plat garde son état précédent
 * pendant l'appel et le conserve si l'API échoue. La fraîcheur affichée vient
 * uniquement de la réponse de `verify`.
 */
export function RestaurateurScreen({
  locale,
  screen,
}: RestaurateurScreenProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const { restaurant } = screen;

  const [freshnessDays, setFreshnessDays] = useState<number | null>(
    restaurant.freshness_days,
  );
  const [menuUpdatedAt, setMenuUpdatedAt] = useState<string | null>(
    restaurant.menu_updated_at,
  );
  const [categories, setCategories] = useState<RestaurateurMenuCategory[]>(
    screen.categories,
  );
  const [confirmState, setConfirmState] = useState<ConfirmState>("idle");
  const [pendingDishes, setPendingDishes] = useState<ReadonlySet<number>>(
    () => new Set(),
  );
  const [toggleError, setToggleError] = useState(false);

  const freshnessLabel =
    freshnessDays === null
      ? t("freshness_none")
      : t("freshness", { days: freshnessDays });
  const verificationDate =
    menuUpdatedAt === null ? "" : formatVerificationDate(menuUpdatedAt);

  async function handleConfirm(): Promise<void> {
    if (confirmState === "pending") {
      return;
    }

    setConfirmState("pending");
    try {
      const result = await confirmMenu(screen.verify_url);
      setFreshnessDays(result.restaurant.freshness_days);
      setMenuUpdatedAt(result.restaurant.menu_updated_at);
      setConfirmState("success");
    } catch {
      setConfirmState("error");
    }
  }

  async function handleToggle(dish: RestaurateurDish): Promise<void> {
    if (pendingDishes.has(dish.id)) {
      return;
    }

    setToggleError(false);
    setPendingDishes((current) => new Set(current).add(dish.id));

    try {
      const result = await toggleDishAvailability(dish.toggle_url);
      setCategories((current) =>
        current.map((entry) => ({
          ...entry,
          dishes: entry.dishes.map((item) =>
            item.id === result.dish.id
              ? { ...item, is_available: result.dish.is_available }
              : item,
          ),
        })),
      );
    } catch {
      setToggleError(true);
    } finally {
      setPendingDishes((current) => {
        const next = new Set(current);
        next.delete(dish.id);
        return next;
      });
    }
  }

  return (
    <main className="container max-w-3xl py-6 sm:py-10">
      <header className="min-w-0">
        <p className="text-[11px] font-bold uppercase tracking-[0.13em] text-secondary">
          {t("eyebrow")}
        </p>
        <div className="mt-1 flex flex-wrap items-start justify-between gap-3">
          <h1 className="min-w-0 break-words font-display text-3xl font-bold leading-tight sm:text-4xl">
            {restaurant.name}
          </h1>
          <a
            href={`/${locale}/restaurants/${restaurant.slug}`}
            className="inline-flex min-h-11 shrink-0 items-center gap-1.5 border border-border bg-card px-3 text-sm font-bold transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground"
          >
            {t("public_link")}
            <ArrowUpRight size={16} aria-hidden="true" />
          </a>
        </div>
        <div className="mt-3 flex flex-wrap items-center gap-3">
          <div className="w-24 shrink-0" aria-hidden="true">
            <FreshnessMeter days={freshnessDays} label={freshnessLabel} />
          </div>
          <p
            aria-live="polite"
            className="text-sm font-bold"
            data-testid="freshness-label"
          >
            {freshnessLabel}
          </p>
        </div>
        <p
          className="mt-1 text-xs text-muted-foreground"
          data-testid="verification-date"
        >
          {verificationDate === ""
            ? t("never_verified")
            : t("last_verified", { date: verificationDate })}
        </p>
      </header>

      <section aria-labelledby="stats-title" className="mt-8">
        <h2
          id="stats-title"
          className="font-display text-xl font-bold"
        >
          {t("stats_title")}
        </h2>
        <dl className="mt-3 grid grid-cols-2 gap-3">
          <div className="min-w-0 border border-border bg-card p-4">
            <dt className="text-xs font-bold uppercase tracking-wide text-muted-foreground">
              {t("views")}
            </dt>
            <dd
              data-testid="stat-views"
              className="mt-1 font-display text-3xl font-bold tabular-nums"
            >
              {formatCount(restaurant.views_count)}
            </dd>
          </div>
          <div className="min-w-0 border border-border bg-card p-4">
            <dt className="text-xs font-bold uppercase tracking-wide text-muted-foreground">
              {t("clicks")}
            </dt>
            <dd
              data-testid="stat-clicks"
              className="mt-1 font-display text-3xl font-bold tabular-nums"
            >
              {formatCount(restaurant.clicks_count)}
            </dd>
          </div>
        </dl>
        <p className="mt-2 text-xs leading-relaxed text-muted-foreground">
          {t("stats_hint")}
        </p>
      </section>

      <section
        aria-labelledby="freshness-title"
        aria-busy={confirmState === "pending"}
        className="mt-6 border border-border bg-card p-4"
      >
        <h2
          id="freshness-title"
          className="font-display text-xl font-bold"
        >
          {t("freshness_title")}
        </h2>

        <button
          type="button"
          onClick={() => void handleConfirm()}
          disabled={confirmState === "pending"}
          className="mt-3 inline-flex min-h-11 items-center justify-center gap-2 bg-primary px-4 text-sm font-bold text-primary-foreground transition-colors hover:bg-primary/90 disabled:cursor-wait disabled:opacity-70"
        >
          <RefreshCw size={16} aria-hidden="true" />
          {confirmState === "pending" ? t("confirming") : t("confirm")}
        </button>

        {confirmState === "success" ? (
          <p role="status" className="mt-3 text-sm font-bold text-primary">
            {t("confirm_success")}
          </p>
        ) : null}
        {confirmState === "error" ? (
          <p role="alert" className="mt-3 text-sm font-bold text-secondary">
            {t("confirm_error")}
          </p>
        ) : null}
      </section>

      <section aria-labelledby="menu-title" className="mt-8">
        <h2 id="menu-title" className="font-display text-xl font-bold">
          {t("menu_title")}
        </h2>
        <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
          {t("menu_hint")}
        </p>

        {toggleError ? (
          <p
            role="alert"
            data-testid="toggle-error"
            className="mt-3 text-sm font-bold text-secondary"
          >
            {t("toggle_error")}
          </p>
        ) : null}

        {categories.length === 0 ? (
          <p className="mt-4 border border-border bg-card p-4 text-sm text-muted-foreground">
            {t("menu_empty")}
          </p>
        ) : (
          <div className="mt-4 flex flex-col gap-6">
            {categories.map((entry, index) => {
              const headingId = `cat-${entry.category?.id ?? `other-${index}`}`;

              return (
                <section
                  key={headingId}
                  aria-labelledby={headingId}
                  className="min-w-0"
                >
                  <h3
                    id={headingId}
                    className="font-display text-lg font-bold"
                  >
                    {entry.category?.name ?? t("uncategorized")}
                  </h3>
                  <ul className="mt-1 flex flex-col border-t border-border">
                    {entry.dishes.map((dish) => {
                      const pending = pendingDishes.has(dish.id);
                      const stateLabel = pending
                        ? t("toggling")
                        : dish.is_available
                          ? t("available")
                          : t("unavailable");

                      return (
                        <li
                          key={dish.id}
                          className="flex flex-wrap items-start justify-between gap-3 border-b border-border py-3"
                        >
                          <div className="min-w-0 flex-1">
                            <p className="break-words font-display text-base font-bold leading-tight">
                              {dish.name}
                            </p>
                            {dish.description !== null ? (
                              <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                                {dish.description}
                              </p>
                            ) : null}
                            <p className="mt-1 text-sm font-bold">
                              {formatPriceFcfa(dish.price)}
                            </p>
                          </div>

                          <button
                            type="button"
                            role="switch"
                            aria-checked={dish.is_available}
                            aria-busy={pending}
                            aria-label={`${dish.name} : ${stateLabel}`}
                            disabled={pending}
                            onClick={() => void handleToggle(dish)}
                            className={cn(
                              "inline-flex min-h-11 min-w-[9rem] shrink-0 items-center justify-center gap-2 border px-3 text-sm font-bold transition-colors",
                              dish.is_available
                                ? "border-primary bg-primary text-primary-foreground"
                                : "border-border bg-muted text-muted-foreground",
                              pending && "cursor-wait opacity-70",
                            )}
                          >
                            {dish.is_available ? (
                              <Check size={16} aria-hidden="true" />
                            ) : (
                              <X size={16} aria-hidden="true" />
                            )}
                            <span>{stateLabel}</span>
                          </button>
                        </li>
                      );
                    })}
                  </ul>
                </section>
              );
            })}
          </div>
        )}
      </section>
    </main>
  );
}
