import Link from "next/link";
import { BadgeCheck, MapPin, Star } from "lucide-react";
import { useTranslations } from "next-intl";
import type { Restaurant } from "@nudf/shared-types";
import { formatDistance, priceRangeLabel } from "@/lib/format";
import { FreshnessBadge, FreshnessMeter } from "@/components/freshness-badge";
import { RestaurantVisual } from "@/components/restaurant-visual";

interface RestaurantCardProps {
  restaurant: Restaurant;
  locale: string;
  /** Photo chargée en priorité : première rangée visible, élément LCP. */
  priority?: boolean;
}

/**
 * Carte resto MAQUIS : photo, nom, cuisine, distance, note et fraîcheur.
 * Le badge « vérifié » repose sur `is_verified` ; la jauge sur
 * `freshness_days` (ADR-010).
 */
export function RestaurantCard({
  restaurant,
  locale,
  priority = false,
}: RestaurantCardProps): React.JSX.Element {
  const t = useTranslations("Restaurants");
  const level =
    restaurant.price_range === null
      ? 0
      : Number.parseInt(restaurant.price_range, 10);
  const rating = new Intl.NumberFormat("fr-FR", {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
  }).format(restaurant.rating_average);
  const freshnessLabel =
    restaurant.freshness_days === null
      ? t("freshness_none")
      : t("freshness", { count: restaurant.freshness_days });

  return (
    <Link
      href={`/${locale}/restaurants/${restaurant.slug}`}
      className="group flex flex-col border border-border bg-card text-card-foreground transition-transform duration-200 hover:-translate-y-1 hover:shadow-[0_14px_30px_rgba(14,77,58,.14)]"
    >
      <RestaurantVisual
        slug={restaurant.slug}
        name={restaurant.name}
        cuisine={restaurant.cuisine_type}
        className="aspect-[4/3]"
        priority={priority}
      />
      <div className="flex flex-1 flex-col gap-2 p-4">
        <div className="flex items-start justify-between gap-2">
          <h2 className="font-display text-2xl font-bold leading-none">
            {restaurant.name}
          </h2>
          {restaurant.is_verified ? (
            <span
              className="mt-0.5 inline-flex shrink-0 items-center gap-1 text-[11px] font-semibold text-primary"
              aria-label={t("verified")}
            >
              <BadgeCheck size={14} aria-hidden="true" />
            </span>
          ) : null}
        </div>

        <p className="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
          {restaurant.cuisine_type !== null ? (
            <span>{restaurant.cuisine_type}</span>
          ) : null}
          <span aria-hidden="true">·</span>
          {restaurant.city !== null ? (
            <span className="inline-flex items-center gap-1">
              <MapPin size={12} aria-hidden="true" />
              {restaurant.city}
            </span>
          ) : null}
          {restaurant.is_demo ? (
            <span
              className="border border-dashed border-border px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide"
              title={t("demo_hint")}
            >
              {t("demo_badge")}
            </span>
          ) : null}
          {Number.isFinite(level) && level >= 1 && level <= 4 ? (
            <span
              className="ml-auto text-xs tracking-tight text-muted-foreground"
              aria-label={priceRangeLabel(restaurant.price_range)}
            >
              {"●".repeat(level)}
              {"○".repeat(4 - level)}
            </span>
          ) : null}
        </p>

        <div className="flex items-center justify-between gap-2 text-sm">
          <span className="inline-flex items-center gap-1 font-bold">
            <Star size={14} aria-hidden="true" />
            {rating} <span className="font-normal text-muted-foreground">({restaurant.rating_count})</span>
          </span>
          <FreshnessBadge days={restaurant.freshness_days} />
        </div>

        <FreshnessMeter
          days={restaurant.freshness_days}
          label={freshnessLabel}
        />

        <div className="mt-auto flex items-center justify-between gap-2 border-t border-border pt-2 text-xs text-muted-foreground">
          <span>
            {restaurant.distance_m !== undefined
              ? formatDistance(restaurant.distance_m)
              : (restaurant.city ?? "Cotonou")}
          </span>
          <span className="font-bold text-secondary">{t("menu_short")}</span>
        </div>
      </div>
    </Link>
  );
}
