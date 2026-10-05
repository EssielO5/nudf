import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { notFound } from "next/navigation";
import { BadgeCheck, Star } from "lucide-react";
import {
  MenuResponseSchema,
  RestaurantDetailResponseSchema,
} from "@nudf/shared-types";
import { ApiClientError, apiGet } from "@/lib/api-client";
import { formatDistance, formatPriceFcfa } from "@/lib/format";
import { priceRangeLabel } from "@/lib/format";
import { ContactLinks } from "@/components/contact-links";
import { FreshnessBadge } from "@/components/freshness-badge";
import { RestaurantVisual } from "@/components/restaurant-visual";

interface RestaurantPageProps {
  params: { locale: string; slug: string };
}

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
  let name = "Nùdutin";
  let description = "";
  try {
    const detail = RestaurantDetailResponseSchema.parse(
      await apiGet(`/restaurants/${params.slug}`),
    );
    name = detail.restaurant.name;
    description =
      detail.restaurant.description ??
      `${detail.restaurant.cuisine_type ?? ""} à ${detail.restaurant.city ?? ""}`.trim();
  } catch {
    // La page affichera le 404 ; métadonnées de repli.
  }

  return {
    title: `${name} — Nùdutin`,
    description,
    openGraph: {
      title: `${name} — Nùdutin`,
      description,
      type: "website",
      locale: "fr_FR",
    },
  };
}

export default async function RestaurantPage({
  params,
}: RestaurantPageProps): Promise<React.JSX.Element> {
  const t = await getTranslations("Restaurants");

  let detailRaw: unknown;
  let menuRaw: unknown;
  try {
    [detailRaw, menuRaw] = await Promise.all([
      apiGet(`/restaurants/${params.slug}`),
      apiGet(`/restaurants/${params.slug}/menu`),
    ]);
  } catch (error) {
    if (error instanceof ApiClientError && error.status === 404) {
      notFound();
    }
    throw error;
  }

  const detail = RestaurantDetailResponseSchema.parse(detailRaw);
  const menu = MenuResponseSchema.parse(menuRaw);
  const restaurant = detail.restaurant;
  const jsonLd: Record<string, unknown> = {
    "@context": "https://schema.org",
    "@type": "Restaurant",
    name: restaurant.name,
    ...(restaurant.cuisine_type !== null
      ? { servesCuisine: restaurant.cuisine_type }
      : {}),
    ...(restaurant.city !== null
      ? {
          address: {
            "@type": "PostalAddress",
            addressLocality: restaurant.city,
            addressCountry: restaurant.country,
          },
        }
      : {}),
    aggregateRating: {
      "@type": "AggregateRating",
      ratingValue: restaurant.rating_average,
      reviewCount: restaurant.rating_count,
    },
  };
  const level =
    restaurant.price_range === null
      ? 0
      : Number.parseInt(restaurant.price_range, 10);

  return (
    <main className="container flex flex-col gap-8 py-8">
      <script
        type="application/ld+json"
        dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd) }}
      />
      <header className="flex flex-col gap-3">
        <div className="overflow-hidden rounded-xl">
          <RestaurantVisual
            slug={restaurant.slug}
            name={restaurant.name}
            size="lg"
          />
        </div>
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="text-3xl font-bold tracking-tight">
            {restaurant.name}
          </h1>
          <FreshnessBadge days={restaurant.freshness_days} />
          {restaurant.is_verified ? (
            <span className="inline-flex items-center gap-1 rounded-full bg-secondary px-2 py-1 text-xs text-secondary-foreground">
              <BadgeCheck size={14} aria-hidden />
              {t("verified")}
            </span>
          ) : null}
        </div>
        <p className="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground">
          {restaurant.cuisine_type !== null ? (
            <span>{restaurant.cuisine_type}</span>
          ) : null}
          {Number.isFinite(level) && level >= 1 && level <= 4 ? (
            <span aria-label={priceRangeLabel(restaurant.price_range)}>
              {"●".repeat(level)}
              {"○".repeat(4 - level)}
            </span>
          ) : null}
          <span className="inline-flex items-center gap-1 font-medium text-foreground">
            <Star size={14} aria-hidden />
            {restaurant.rating_average.toFixed(1)} ({restaurant.rating_count})
          </span>
          {restaurant.distance_m !== undefined ? (
            <span>{formatDistance(restaurant.distance_m)}</span>
          ) : null}
        </p>
        {restaurant.description !== null ? (
          <p className="max-w-prose">{restaurant.description}</p>
        ) : null}
        <ContactLinks
          slug={restaurant.slug}
          phone={restaurant.phone}
          address={restaurant.address}
          city={restaurant.city}
        />
      </header>

      <nav
        aria-label={t("menu_title")}
        className="sticky top-14 z-10 -mx-1 overflow-x-auto border-b bg-background/95 py-2 backdrop-blur"
      >
        <ul className="flex gap-2">
          {menu.categories.map(({ category }) => (
            <li key={category.id} className="shrink-0">
              <a
                href={`#cat-${category.id}`}
                className="inline-block whitespace-nowrap rounded-full border px-3 py-1 text-sm hover:border-primary"
              >
                {category.name}
              </a>
            </li>
          ))}
        </ul>
      </nav>

      {restaurant.opening_hours !== null ? (
        <section aria-label={t("opening_hours")}>
          <h2 className="mb-2 text-xl font-semibold">{t("opening_hours")}</h2>
          <dl className="grid max-w-md grid-cols-2 gap-x-6 gap-y-1 text-sm">
            {WEEK_DAYS.map((day) => {
              const hours = restaurant.opening_hours?.[day];
              if (hours === undefined) {
                return null;
              }
              return (
                <div key={day} className="flex justify-between gap-2">
                  <dt className="capitalize text-muted-foreground">{day}</dt>
                  <dd>
                    {hours.open !== null && hours.close !== null
                      ? `${hours.open} – ${hours.close}`
                      : "—"}
                  </dd>
                </div>
              );
            })}
          </dl>
        </section>
      ) : null}

      <section aria-label={t("menu_title")}>
        <h2 className="mb-4 text-xl font-semibold">{t("menu_title")}</h2>
        <div className="flex flex-col gap-6">
          {menu.categories.map(({ category, dishes }) => (
            <div
              key={category.id}
              id={`cat-${category.id}`}
              className="scroll-mt-32"
            >
              <h3 className="mb-2 text-lg font-semibold">{category.name}</h3>
              <ul className="flex flex-col divide-y rounded-lg border">
                {dishes.map((dish) => (
                  <li
                    key={dish.id}
                    className={
                      dish.is_available ? "p-4" : "p-4 opacity-60"
                    }
                  >
                    <div className="flex items-baseline justify-between gap-4">
                      <p className="font-medium">{dish.name}</p>
                      <p className="shrink-0 font-semibold">
                        {formatPriceFcfa(dish.price)}
                      </p>
                    </div>
                    {dish.description !== null ? (
                      <p className="mt-1 text-sm text-muted-foreground">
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
    </main>
  );
}
