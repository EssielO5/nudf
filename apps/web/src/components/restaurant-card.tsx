import { BadgeCheck, MapPin, Star } from "lucide-react";
import { useTranslations } from "next-intl";
import type { Restaurant } from "@nudf/shared-types";
import { formatDistance } from "@/lib/format";
import { priceRangeLabel } from "@/lib/format";
import { FreshnessBadge } from "@/components/freshness-badge";

interface RestaurantCardProps {
  restaurant: Restaurant;
  locale: string;
}

/** Carte resto (liste). Le badge « vérifié » repose sur `is_verified` ;
 * la fraîcheur « il y a X jours » arrive en Phase 2 (`menu_updated_at`). */
export function RestaurantCard({
  restaurant,
  locale,
}: RestaurantCardProps): React.JSX.Element {
  const t = useTranslations("Restaurants");
  const level =
    restaurant.price_range === null
      ? 0
      : Number.parseInt(restaurant.price_range, 10);

  return (
    <a
      href={`/${locale}/restaurants/${restaurant.slug}`}
      className="flex flex-col gap-2 rounded-lg border bg-card p-4 text-card-foreground shadow-sm transition-colors hover:border-primary"
    >
      <div className="flex items-start justify-between gap-2">
        <h2 className="text-lg font-semibold leading-tight">
          {restaurant.name}
        </h2>
        <FreshnessBadge days={restaurant.freshness_days} />
        {restaurant.is_verified ? (
          <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-secondary px-2 py-1 text-xs text-secondary-foreground">
            <BadgeCheck size={14} aria-hidden />
            {t("verified")}
          </span>
        ) : null}
      </div>
      <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
        {restaurant.cuisine_type !== null ? (
          <span>{restaurant.cuisine_type}</span>
        ) : null}
        {Number.isFinite(level) && level >= 1 && level <= 4 ? (
          <span aria-label={priceRangeLabel(restaurant.price_range)}>
            {"●".repeat(level)}
            {"○".repeat(4 - level)}
          </span>
        ) : null}
        {restaurant.city !== null ? (
          <span className="inline-flex items-center gap-1">
            <MapPin size={14} aria-hidden />
            {restaurant.city}
          </span>
        ) : null}
      </p>
      <p className="flex items-center gap-3 text-sm">
        <span className="inline-flex items-center gap-1 font-medium">
          <Star size={14} aria-hidden />
          {restaurant.rating_average.toFixed(1)} ({restaurant.rating_count})
        </span>
        {restaurant.distance_m !== undefined ? (
          <span className="text-muted-foreground">
            {formatDistance(restaurant.distance_m)}
          </span>
        ) : null}
      </p>
    </a>
  );
}
