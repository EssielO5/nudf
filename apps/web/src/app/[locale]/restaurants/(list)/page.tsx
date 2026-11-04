import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { RestaurantListResponseSchema } from "@nudf/shared-types";
import { apiGet } from "@/lib/api-client";
import { readPerPage } from "@/lib/pagination";
import { firstQuery } from "@/lib/search-params";
import { EmptyState } from "@/components/empty-state";
import { Pagination } from "@/components/pagination";
import { RestaurantCard } from "@/components/restaurant-card";
import { RestaurantFilters } from "@/components/restaurant-filters";

interface RestaurantsPageProps {
  params: Promise<{ locale: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}

// Données de découverte : toujours rendues à la demande (pas de prerender).
// Sans cela, `next build` appellerait l'API au build (CI sans API = échec)
// et figerait la liste (contraire à l'objectif « fraîcheur »).
export const dynamic = "force-dynamic";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({
    locale,
    namespace: "Restaurants",
  });
  return { title: t("title") };
}

export default async function RestaurantsPage({
  params,
  searchParams,
}: RestaurantsPageProps): Promise<React.JSX.Element> {
  const [resolvedParams, resolvedSearchParams] = await Promise.all([
    params,
    searchParams,
  ]);
  const t = await getTranslations("Restaurants");
  const perPage = readPerPage(firstQuery(resolvedSearchParams.per_page));

  const data = RestaurantListResponseSchema.parse(
    await apiGet("/restaurants", {
      lat: firstQuery(resolvedSearchParams.lat),
      lng: firstQuery(resolvedSearchParams.lng),
      radius: firstQuery(resolvedSearchParams.radius),
      cuisine_type: firstQuery(resolvedSearchParams.cuisine_type),
      price_range: firstQuery(resolvedSearchParams.price_range),
      city: firstQuery(resolvedSearchParams.city),
      fresh: firstQuery(resolvedSearchParams.fresh),
      sort: firstQuery(resolvedSearchParams.sort),
      page: firstQuery(resolvedSearchParams.page),
      per_page: perPage,
    }),
  );

  // Seuls les params réellement présents sont rejoués dans les liens ; la
  // taille de page est celle effectivement appliquée (bornée).
  const preserved: Record<string, string> = {};
  if (firstQuery(resolvedSearchParams.per_page) !== undefined) {
    preserved.per_page = String(perPage);
  }
  for (const key of [
    "lat",
    "lng",
    "radius",
    "cuisine_type",
    "price_range",
    "city",
    "fresh",
    "sort",
  ] as const) {
    const value = firstQuery(resolvedSearchParams[key]);
    if (value !== undefined && value !== "") {
      preserved[key] = value;
    }
  }

  const basePath = `/${resolvedParams.locale}/restaurants`;

  return (
    <main className="container flex flex-col gap-6 py-8" id="tables">
      <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
        <h1 className="max-w-xl font-display text-4xl font-bold leading-none sm:text-5xl">
          {t("list_heading")}
        </h1>
        <p className="max-w-xs text-sm leading-relaxed text-muted-foreground sm:text-right">
          {t("list_subtitle")}
        </p>
      </div>
      <Suspense>
        <RestaurantFilters />
      </Suspense>
      <p className="text-sm text-muted-foreground" role="status">
        {t("results", { count: data.meta.total })}
      </p>
      {data.data.length === 0 ? (
        <EmptyState title={t("empty_title")} hint={t("empty_hint")} />
      ) : (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {data.data.map((restaurant, index) => (
            <RestaurantCard
              key={restaurant.id}
              restaurant={restaurant}
              locale={resolvedParams.locale}
              // Première rangée desktop (grille lg:grid-cols-3) : photo
              // prioritaire, candidate LCP (cf. e2e "première rangée").
              priority={index < 3}
            />
          ))}
        </div>
      )}
      <Pagination
        meta={data.meta}
        basePath={basePath}
        params={preserved}
        prevLabel={t("prev")}
        nextLabel={t("next")}
        pageLabel={(page, pages) => t("page_of", { page, pages })}
      />
    </main>
  );
}
