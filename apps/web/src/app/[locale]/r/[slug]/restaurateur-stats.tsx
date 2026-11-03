"use client";

import { useTranslations } from "next-intl";
import type { Restaurant } from "@nudf/shared-types";
import { formatCount } from "@/lib/format";

interface RestaurateurStatsProps {
  restaurant: Restaurant;
}

/** Les deux totaux bruts : vues de la fiche et clics vers le contact. */
export function RestaurateurStats({
  restaurant,
}: RestaurateurStatsProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");

  return (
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
  );
}
