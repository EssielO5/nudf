"use client";

import Link from "next/link";
import { ArrowUpRight } from "lucide-react";
import { useTranslations } from "next-intl";
import type { Restaurant } from "@nudf/shared-types";
import { FreshnessMeter } from "@/components/freshness-badge";
import { formatVerificationDate } from "@/lib/format";

interface RestaurateurHeaderProps {
  restaurant: Restaurant;
  locale: string;
  freshnessDays: number | null;
  menuUpdatedAt: string | null;
}

/** En-tête de l'écran restaurateur : nom, lien public et fraîcheur. */
export function RestaurateurHeader({
  restaurant,
  locale,
  freshnessDays,
  menuUpdatedAt,
}: RestaurateurHeaderProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const freshnessLabel =
    freshnessDays === null
      ? t("freshness_none")
      : t("freshness", { days: freshnessDays });
  const verificationDate =
    menuUpdatedAt === null ? "" : formatVerificationDate(menuUpdatedAt);

  return (
    <header className="min-w-0">
      <p className="text-[11px] font-bold uppercase tracking-[0.13em] text-secondary">
        {t("eyebrow")}
      </p>
      <div className="mt-1 flex flex-wrap items-start justify-between gap-3">
        <h1 className="min-w-0 break-words font-display text-3xl font-bold leading-tight sm:text-4xl">
          {restaurant.name}
        </h1>
        <Link
          href={`/${locale}/restaurants/${restaurant.slug}`}
          className="inline-flex min-h-11 shrink-0 items-center gap-1.5 border border-border bg-card px-3 text-sm font-bold transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground"
        >
          {t("public_link")}
          <ArrowUpRight size={16} aria-hidden="true" />
        </Link>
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
  );
}
