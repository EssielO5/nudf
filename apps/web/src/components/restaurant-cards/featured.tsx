import Link from "next/link";
import { ArrowUpRight } from "lucide-react";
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
 * Variante mise en avant (#50) : une fiche large qui occupe deux colonnes sur
 * ordinateur. Elle donne de la place à la description réelle et à la preuve de
 * fraîcheur, sans inventer de note ni de badge.
 */
export function FeaturedRestaurantCard({
  restaurant,
  locale,
  priority = false,
}: RestaurantCardProps): React.JSX.Element {
  const t = useTranslations("Restaurants");

  return (
    <Link
      href={`/${locale}/restaurants/${restaurant.slug}`}
      data-card-variant="featured"
      className="group flex min-w-0 flex-col border-2 border-primary/35 bg-card text-card-foreground shadow-[0_10px_24px_rgba(14,77,58,.08)] transition-transform duration-200 hover:-translate-y-1 hover:shadow-[0_18px_38px_rgba(14,77,58,.18)] motion-reduce:hover:translate-y-0 sm:col-span-2 sm:grid sm:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]"
    >
      <RestaurantVisual
        slug={restaurant.slug}
        name={restaurant.name}
        cuisine={restaurant.cuisine_type}
        className="aspect-[16/10] sm:aspect-auto sm:h-full sm:min-h-[19rem]"
        priority={priority}
        sizes="(max-width: 640px) 100vw, (max-width: 1024px) 52vw, 34vw"
      />
      <div className="flex min-w-0 flex-col gap-3 p-5 sm:p-6">
        <div className="flex flex-wrap items-center gap-2">
          <FreshnessBadge days={restaurant.freshness_days} />
          <RestaurantVerifiedMark verified={restaurant.is_verified} withLabel />
          <RestaurantDemoBadge demo={restaurant.is_demo} />
        </div>

        <div className="min-w-0">
          <h2 className="break-words font-display text-3xl font-bold leading-none sm:text-4xl">
            {restaurant.name}
          </h2>
          <RestaurantPlaceLine restaurant={restaurant} className="mt-2" />
        </div>

        {restaurant.description !== null ? (
          <p className="break-words text-sm leading-relaxed text-muted-foreground">
            {restaurant.description}
          </p>
        ) : null}

        <FreshnessMeter days={restaurant.freshness_days} />

        <div className="mt-auto flex flex-wrap items-end justify-between gap-3 border-t border-border pt-3 text-sm">
          <RestaurantRating restaurant={restaurant} />
          <span className="inline-flex items-center gap-2 text-xs text-muted-foreground">
            {restaurant.distance_m !== undefined ? (
              <span>{formatDistance(restaurant.distance_m)}</span>
            ) : null}
            <span className="inline-flex items-center gap-0.5 font-bold text-secondary">
              {t("menu_cta")}
              <ArrowUpRight size={14} aria-hidden="true" />
            </span>
          </span>
        </div>
      </div>
    </Link>
  );
}
