import { BadgeCheck, MapPin, Star } from "lucide-react";
import { useTranslations } from "next-intl";
import type { Restaurant } from "@nudf/shared-types";
import { cn } from "@/lib/utils";
import { priceRangeLabel } from "@/lib/format";

export interface RestaurantCardProps {
  restaurant: Restaurant;
  locale: string;
  /** Photo chargée en priorité : première rangée visible, élément LCP. */
  priority?: boolean;
}

/**
 * Fragments partagés par les trois variantes de fiche (#50) : la donnée et sa
 * lecture restent identiques, seule la composition change.
 */

export function RestaurantRating({
  restaurant,
  className,
}: {
  restaurant: Restaurant;
  className?: string;
}): React.JSX.Element {
  const rating = new Intl.NumberFormat("fr-FR", {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
  }).format(restaurant.rating_average);

  return (
    <span className={cn("inline-flex items-center gap-1 font-bold", className)}>
      <Star size={14} aria-hidden="true" />
      {rating}
      <span className="font-normal text-muted-foreground">
        ({restaurant.rating_count})
      </span>
    </span>
  );
}

export function RestaurantPriceMarks({
  priceRange,
  className,
}: {
  priceRange: string | null;
  className?: string;
}): React.JSX.Element | null {
  const level =
    priceRange === null ? 0 : Number.parseInt(priceRange, 10);

  if (!Number.isFinite(level) || level < 1 || level > 4) {
    return null;
  }

  return (
    <span
      className={cn("tracking-tight text-muted-foreground", className)}
      aria-label={priceRangeLabel(priceRange)}
    >
      {"●".repeat(level)}
      {"○".repeat(4 - level)}
    </span>
  );
}

export function RestaurantVerifiedMark({
  verified,
  withLabel = false,
}: {
  verified: boolean;
  withLabel?: boolean;
}): React.JSX.Element | null {
  const t = useTranslations("Restaurants");

  if (!verified) {
    return null;
  }

  return (
    <span
      className="inline-flex shrink-0 items-center gap-1 text-[11px] font-semibold text-primary"
      aria-label={t("verified")}
    >
      <BadgeCheck size={14} aria-hidden="true" />
      {withLabel ? <span>{t("verified")}</span> : null}
    </span>
  );
}

export function RestaurantDemoBadge({
  demo,
}: {
  demo: boolean;
}): React.JSX.Element | null {
  const t = useTranslations("Restaurants");

  if (!demo) {
    return null;
  }

  return (
    <span
      className="border border-dashed border-border px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide"
      title={t("demo_hint")}
    >
      {t("demo_badge")}
    </span>
  );
}

export function RestaurantPlaceLine({
  restaurant,
  className,
}: {
  restaurant: Restaurant;
  className?: string;
}): React.JSX.Element {
  return (
    <p
      className={cn(
        "flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 break-words text-sm text-muted-foreground",
        className,
      )}
    >
      {restaurant.cuisine_type !== null ? (
        <span>{restaurant.cuisine_type}</span>
      ) : null}
      {restaurant.cuisine_type !== null && restaurant.city !== null ? (
        <span aria-hidden="true">·</span>
      ) : null}
      {restaurant.city !== null ? (
        <span className="inline-flex items-center gap-1">
          <MapPin size={12} aria-hidden="true" />
          {restaurant.city}
        </span>
      ) : null}
      <RestaurantPriceMarks priceRange={restaurant.price_range} className="text-xs" />
    </p>
  );
}
