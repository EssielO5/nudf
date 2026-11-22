import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { notFound } from "next/navigation";
import { BadgeCheck, Star } from "lucide-react";
import { ApiClientError } from "@/lib/api-client";
import { formatDistance, formatPriceFcfa, priceRangeLabel } from "@/lib/format";
import {
  buildRestaurantJsonLd,
  serializeJsonLd,
} from "@/lib/restaurant-json-ld";
import {
  publicPageMetadata,
  restaurantDetailUrl,
} from "@/lib/seo";
import {
  getRestaurantDetail,
  getRestaurantMenu,
} from "@/lib/restaurants";
import { ContactLinks } from "@/components/contact-links";
import { FreshnessBadge } from "@/components/freshness-badge";
import { RestaurantVisual } from "@/components/restaurant-visual";

interface RestaurantPageProps {
  params: Promise<{ locale: string; slug: string }>;
}

// Une visite de fiche doit compter une vue (ADR-013) : rendu à la demande,
// jamais servi depuis le cache de route.
export const dynamic = "force-dynamic";

const WEEK_DAYS = [
  "lundi",
  "mardi",
  "mercredi",
  "jeudi",
  "vendredi",
  "samedi",
  "dimanche",
] as const;

export async function generateMetadata({
  params,
}: RestaurantPageProps): Promise<Metadata> {
  const { locale, slug } = await params;
  const t = await getTranslations({ locale, namespace: "Restaurants" });
  let name = "Nùdutin";
  let description = "";
  let canonical: string | null = null;
  try {
    const detail = await getRestaurantDetail(slug);
    name = detail.restaurant.name;
    const location = [
      detail.restaurant.cuisine_type,
      detail.restaurant.city,
    ]
      .filter(
        (part): part is string =>
          part !== null && part.trim() !== "",
      )
      .join(" à ");
    description = detail.restaurant.description?.trim() || location;
    canonical = restaurantDetailUrl(locale, detail.restaurant.slug);
  } catch {
    // La page affichera le 404 ; métadonnées de repli, sans canonical.
  }

  const title = `${name} - Nùdutin`;
  const shareDescription =
    description === "" ? t("list_subtitle") : description;

  return publicPageMetadata({
    title,
    description: shareDescription,
    canonical,
  });
}

export default async function RestaurantPage({
  params,
}: RestaurantPageProps): Promise<React.JSX.Element> {
  const { locale, slug } = await params;
  const t = await getTranslations("Restaurants");

  const [detail, menu] = await Promise.all([
    getRestaurantDetail(slug),
    getRestaurantMenu(slug),
  ]).catch((error: unknown) => {
    if (error instanceof ApiClientError && error.status === 404) {
      notFound();
    }
    throw error;
  });

  const restaurant = detail.restaurant;
  const jsonLd = buildRestaurantJsonLd({
    restaurant,
    menu,
    locale: locale,
  });
  const level =
    restaurant.price_range === null
      ? 0
      : Number.parseInt(restaurant.price_range, 10);

  return (
    <main className="flex flex-col">
      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{ __html: serializeJsonLd(jsonLd) }}
      />

      <header className="relative overflow-hidden bg-primary text-primary-foreground">
        <RestaurantVisual
          slug={restaurant.slug}
          name={restaurant.name}
          cuisine={restaurant.cuisine_type}
          size="xl"
          priority
          sizes="100vw"
        />
        <div
          aria-hidden="true"
          className="absolute inset-0"
          style={{
            background:
              "linear-gradient(180deg, rgba(9,52,40,.10) 0%, rgba(9,52,40,.55) 52%, rgba(9,52,40,.96) 100%)",
          }}
        />
        <div className="container absolute inset-x-0 bottom-0 pb-5 md:pb-7">
          <div className="flex flex-wrap items-center gap-3">
            <h1 className="font-display text-4xl font-bold leading-none sm:text-5xl md:text-6xl">
              {restaurant.name}
            </h1>
            {restaurant.is_verified ? (
              <span className="inline-flex items-center gap-1 border border-primary-foreground/40 bg-primary-foreground/10 px-2 py-1 text-xs font-semibold">
                <BadgeCheck size={14} aria-hidden="true" />
                {t("verified")}
              </span>
            ) : null}
            {restaurant.is_demo ? (
              <span
                className="inline-flex items-center gap-1 border border-dashed border-primary-foreground/40 px-2 py-1 text-xs font-semibold"
                title={t("demo_hint")}
              >
                {t("demo_notice")}
              </span>
            ) : null}
          </div>
          <p className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-primary-foreground/85">
            {restaurant.cuisine_type !== null ? (
              <span>{restaurant.cuisine_type}</span>
            ) : null}
            {Number.isFinite(level) && level >= 1 && level <= 4 ? (
              <span aria-label={priceRangeLabel(restaurant.price_range)}>
                {"●".repeat(level)}
                {"○".repeat(4 - level)}
              </span>
            ) : null}
            <span className="inline-flex items-center gap-1 font-bold">
              <Star size={14} aria-hidden="true" />
              {restaurant.rating_average.toFixed(1)} ({restaurant.rating_count})
            </span>
            {restaurant.distance_m !== undefined ? (
              <span>{formatDistance(restaurant.distance_m)}</span>
            ) : null}
          </p>
        </div>
      </header>

      <div className="container grid gap-8 py-8 lg:grid-cols-[minmax(0,1fr)_320px]">
        <div className="order-1 min-w-0 lg:order-1">
          <nav
            aria-label={t("menu_title")}
            className="sticky top-16 z-10 -mx-1 mb-5 overflow-x-auto border-b border-border bg-background/95 py-2 backdrop-blur"
          >
            <ul className="flex gap-2">
              {menu.categories.map(({ category }) => (
                <li key={category.id} className="shrink-0">
                  <a
                    href={`#cat-${category.id}`}
                    className="inline-block whitespace-nowrap border border-border px-3 py-1.5 text-sm font-semibold transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground"
                  >
                    {category.name}
                  </a>
                </li>
              ))}
            </ul>
          </nav>

          <section aria-label={t("menu_title")}>
            <h2 className="mb-4 font-display text-3xl font-bold">
              {t("menu_title")}
            </h2>
            <div className="flex flex-col gap-7">
              {menu.categories.map(({ category, dishes }) => (
                <div
                  key={category.id}
                  id={`cat-${category.id}`}
                  className="scroll-mt-32"
                >
                  <h3 className="mb-2 font-display text-xl font-bold">
                    {category.name}
                  </h3>
                  <ul className="flex flex-col border-t border-border">
                    {dishes.map((dish) => (
                      <li
                        key={dish.id}
                        className={
                          dish.is_available
                            ? "border-b border-border py-4"
                            : "border-b border-border py-4 opacity-60"
                        }
                      >
                        <div className="flex items-baseline justify-between gap-4">
                          <p className="font-display text-lg font-bold leading-tight">
                            {dish.name}
                          </p>
                          <p className="shrink-0 text-sm font-bold">
                            {formatPriceFcfa(dish.price)}
                          </p>
                        </div>
                        {dish.description !== null ? (
                          <p className="mt-1 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                            {dish.description}
                          </p>
                        ) : null}
                        <p className="mt-1 text-xs text-muted-foreground">
                          {dish.is_available ? "" : `${t("unavailable")} · `}
                          {dish.ingredients.join(", ")}
                          {dish.preparation_time !== null
                            ? ` · ${dish.preparation_time} min`
                            : ""}
                        </p>
                      </li>
                    ))}
                  </ul>
                </div>
              ))}
            </div>
          </section>
        </div>

        <aside className="order-2 flex flex-col gap-4 lg:order-2">
          <div className="border border-border bg-card p-5">
            <FreshnessBadge days={restaurant.freshness_days} />
            {restaurant.description !== null ? (
              <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                {restaurant.description}
              </p>
            ) : null}
            <div className="mt-4 border-t border-border pt-4">
              <ContactLinks
                slug={restaurant.slug}
                phone={restaurant.phone}
                address={restaurant.address}
                city={restaurant.city}
              />
            </div>
          </div>

          {restaurant.opening_hours !== null ? (
            <div className="border border-border bg-card p-5">
              <h2 className="font-display text-xl font-bold">
                {t("opening_hours")}
              </h2>
              <dl className="mt-3 flex flex-col gap-1.5 text-sm">
                {WEEK_DAYS.map((day) => {
                  const hours = restaurant.opening_hours?.[day];
                  if (hours === undefined) {
                    return null;
                  }
                  return (
                    <div key={day} className="flex justify-between gap-3">
                      <dt className="capitalize text-muted-foreground">{day}</dt>
                      <dd className="font-medium">
                        {hours.open !== null && hours.close !== null
                          ? `${hours.open} - ${hours.close}`
                          : "-"}
                      </dd>
                    </div>
                  );
                })}
              </dl>
            </div>
          ) : null}
        </aside>
      </div>
    </main>
  );
}
