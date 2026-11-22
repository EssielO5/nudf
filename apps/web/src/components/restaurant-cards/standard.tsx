import Link from "next/link";
import { useTranslations } from "next-intl";
import { formatDistance } from "@/lib/format";
import { FreshnessBadge, FreshnessMeter } from "@/components/freshness-badge";
import { RestaurantVisual } from "@/components/restaurant-visual";
import {
  RestaurantDemoBadge,
  RestaurantPlaceLine,
  RestaurantRating,
  RestaurantVerifiedMark,
  type RestaurantCardProps,
} from "@/components/restaurant-cards/card-parts";

/**
 * Variante standard (#50) : la carte historique MAQUIS, photo 4/3, nom,
 * adresse, note et jauge de fraîcheur. Elle reste le repli de toutes les
 * autres variantes.
 */
export function StandardRestaurantCard({
  restaurant,
  locale,
  priority = false,
}: RestaurantCardProps): React.JSX.Element {
  const t = useTranslations("Restaurants");

  return (
    <Link
      href={`/${locale}/restaurants/${restaurant.slug}`}
      data-card-variant="standard"
      className="group flex min-w-0 flex-col border border-border bg-card text-card-foreground transition-transform duration-200 hover:-translate-y-1 hover:shadow-[0_14px_30px_rgba(14,77,58,.14)] motion-reduce:hover:translate-y-0"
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
          <h2 className="min-w-0 break-words font-display text-2xl font-bold leading-none">
            {restaurant.name}
          </h2>
          <RestaurantVerifiedMark verified={restaurant.is_verified} />
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <RestaurantPlaceLine restaurant={restaurant} className="text-sm" />
          <RestaurantDemoBadge demo={restaurant.is_demo} />
        </div>

        <div className="flex items-center justify-between gap-2 text-sm">
          <RestaurantRating restaurant={restaurant} />
          <FreshnessBadge days={restaurant.freshness_days} />
        </div>

        <FreshnessMeter days={restaurant.freshness_days} />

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
