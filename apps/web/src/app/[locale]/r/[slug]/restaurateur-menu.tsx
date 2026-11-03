"use client";

import { Check, X } from "lucide-react";
import { useTranslations } from "next-intl";
import type {
  RestaurateurDish,
  RestaurateurMenuCategory,
} from "@nudf/shared-types";
import { formatPriceFcfa } from "@/lib/format";
import { cn } from "@/lib/utils";

interface RestaurateurMenuProps {
  categories: RestaurateurMenuCategory[];
  pendingDishes: ReadonlySet<number>;
  toggleError: boolean;
  onToggle: (dish: RestaurateurDish) => void;
}

/** Menu par catégories, chaque plat avec son toggle de disponibilité. */
export function RestaurateurMenu({
  categories,
  pendingDishes,
  toggleError,
  onToggle,
}: RestaurateurMenuProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");

  return (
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
                          onClick={() => onToggle(dish)}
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
  );
}
