import { MapPin } from "lucide-react";
import { useTranslations } from "next-intl";
import type { FeaturedRestaurant } from "@/lib/featured-restaurant";
import { formatPriceFcfa } from "@/lib/format";
import { FreshnessBadge } from "@/components/freshness-badge";
import { RestaurantVisual } from "@/components/restaurant-visual";

interface FeaturedRestaurantCardProps {
  featured: FeaturedRestaurant;
  locale: string;
}

/**
 * Carte « À la une » : un restaurant réellement frais, sa photo de démo, son
 * menu disponible et le lien vers sa fiche. Le badge de fraîcheur porte la
 * preuve de mise à jour (ADR-010) ; aucune date n'est calculée côté front.
 */
export function FeaturedRestaurantCard({
  featured,
  locale,
}: FeaturedRestaurantCardProps): React.JSX.Element {
  const t = useTranslations("Home");
  const { restaurant, dishes } = featured;

  return (
    <aside
      data-testid="featured-card"
      aria-label={`${t("featured_label")} - ${restaurant.name}`}
      className="w-full max-w-sm justify-self-start bg-card p-2 text-card-foreground shadow-[0_24px_60px_rgba(9,52,40,.35)] md:justify-self-end"
    >
      <div className="border border-border/80">
        <RestaurantVisual
          slug={restaurant.slug}
          name={restaurant.name}
          className="aspect-[16/10]"
          sizes="(max-width: 768px) 100vw, 384px"
        />
        <div className="p-4">
          <div className="flex items-start justify-between gap-3 border-b border-border pb-3">
            <div>
              <p className="text-[11px] font-bold uppercase tracking-[0.13em] text-secondary">
                {t("featured_label")}
              </p>
              <h2 className="mt-1 font-display text-2xl font-bold leading-none">
                {restaurant.name}
              </h2>
              <p className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-muted-foreground">
                {restaurant.cuisine_type !== null ? (
                  <span>{restaurant.cuisine_type}</span>
                ) : null}
                {restaurant.city !== null ? (
                  <span className="inline-flex items-center gap-1">
                    <MapPin size={12} aria-hidden="true" />
                    {restaurant.city}
                  </span>
                ) : null}
              </p>
            </div>
            <FreshnessBadge days={restaurant.freshness_days} />
          </div>

          <div className="mt-2">
            {dishes.length > 0 ? (
              <ul>
                {dishes.map((dish) => (
                  <li
                    key={dish.id}
                    className="flex items-baseline justify-between gap-4 border-b border-dashed border-border py-2 text-sm last:border-b-0"
                  >
                    <span className="font-semibold">{dish.name}</span>
                    <span className="shrink-0 text-muted-foreground">
                      {formatPriceFcfa(dish.price)}
                    </span>
                  </li>
                ))}
              </ul>
            ) : (
              <p className="py-2 text-sm leading-relaxed text-muted-foreground">
                {restaurant.description ?? t("featured_no_menu")}
              </p>
            )}
          </div>

          <div className="mt-3 flex justify-end border-t border-border pt-3 text-xs">
            <a
              href={`/${locale}/restaurants/${restaurant.slug}`}
              className="inline-flex min-h-11 items-center font-bold text-secondary underline underline-offset-4"
            >
              {t("featured_link")}
            </a>
          </div>
        </div>
      </div>
    </aside>
  );
}

/**
 * État vide honnête quand aucun menu n'est frais : pas de nom, pas de prix,
 * pas de date inventés, seulement le constat et le chemin vers toutes les tables.
 */
export function FeaturedRestaurantEmpty({
  locale,
}: {
  locale: string;
}): React.JSX.Element {
  const t = useTranslations("Home");

  return (
    <aside
      data-testid="featured-empty"
      aria-label={t("featured_label")}
      className="w-full max-w-sm justify-self-start border border-border bg-card p-6 text-card-foreground shadow-[0_24px_60px_rgba(9,52,40,.35)] md:justify-self-end"
    >
      <p className="text-[11px] font-bold uppercase tracking-[0.13em] text-secondary">
        {t("featured_label")}
      </p>
      <p className="mt-2 font-display text-2xl font-bold leading-tight">
        {t("fresh_counter", { count: 0 })}
      </p>
      <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
        {t("featured_empty_hint")}
      </p>
      <a
        href={`/${locale}/restaurants`}
        className="mt-4 inline-flex min-h-11 items-center font-bold text-secondary underline underline-offset-4"
      >
        {t("cta_all")}
      </a>
    </aside>
  );
}
