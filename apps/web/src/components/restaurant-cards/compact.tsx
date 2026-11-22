import Link from "next/link";
import { useTranslations } from "next-intl";
import { formatDistance } from "@/lib/format";
import { FreshnessBadge, FreshnessMeter } from "@/components/freshness-badge";
import { RestaurantVisual } from "@/components/restaurant-visual";
import {
  RestaurantDemoBadge,
  RestaurantPriceMarks,
  RestaurantRating,
  RestaurantVerifiedMark,
  type RestaurantCardProps,
} from "@/components/restaurant-cards/card-parts";

/**
 * Variante compacte (#50) : une ligne dense pour faire tenir davantage de
 * tables à l'écran. La photo reste petite, la fraîcheur et la distance
 * restent visibles.
 */
export function CompactRestaurantCard({
  restaurant,
  locale,
  priority = false,
}: RestaurantCardProps): React.JSX.Element {
  const t = useTranslations("Restaurants");

  return (
    <Link
      href={`/${locale}/restaurants/${restaurant.slug}`}
      data-card-variant="compact"
      className="group flex min-h-36 min-w-0 items-stretch border border-border bg-card text-card-foreground transition-transform duration-200 hover:-translate-y-1 hover:shadow-[0_14px_30px_rgba(14,77,58,.14)] motion-reduce:hover:translate-y-0"
    >
      <RestaurantVisual
        slug={restaurant.slug}
        name={restaurant.name}
        cuisine={restaurant.cuisine_type}
        className="aspect-auto w-28 shrink-0 self-stretch sm:w-36"
        priority={priority}
        sizes="144px"
      />
      <div className="flex min-w-0 flex-1 flex-col gap-2 p-3">
        <div className="flex items-start justify-between gap-2">
          <h2 className="min-w-0 break-words font-display text-xl font-bold leading-tight">
            {restaurant.name}
          </h2>
          <RestaurantVerifiedMark verified={restaurant.is_verified} />
        </div>

        <p className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 break-words text-xs text-muted-foreground">
          {restaurant.cuisine_type !== null ? (
            <span>{restaurant.cuisine_type}</span>
          ) : null}
          {restaurant.city !== null ? <span>{restaurant.city}</span> : null}
          <RestaurantPriceMarks
            priceRange={restaurant.price_range}
            className="text-[11px]"
          />
          <RestaurantDemoBadge demo={restaurant.is_demo} />
        </p>

        {restaurant.description !== null ? (
          <p className="line-clamp-3 break-words text-xs leading-relaxed text-muted-foreground">
            {restaurant.description}
          </p>
        ) : null}

        <FreshnessMeter days={restaurant.freshness_days} />

        <div className="mt-auto flex flex-wrap items-center justify-between gap-2 text-xs">
          <RestaurantRating restaurant={restaurant} />
          <FreshnessBadge days={restaurant.freshness_days} />
        </div>

        <div className="flex items-center justify-between gap-2 border-t border-border pt-2 text-[11px] text-muted-foreground">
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
