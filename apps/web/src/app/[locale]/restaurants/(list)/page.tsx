import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { getTranslations } from "next-intl/server";
import { Suspense } from "react";
import { isValidationErrorFor } from "@/lib/api-client";
import {
  isFreshFilter,
  readRestaurantListState,
} from "@/lib/list-state";
import { getRestaurantList } from "@/lib/restaurants";
import {
  paginationLinks,
  publicPageMetadata,
  restaurantListUrl,
} from "@/lib/seo";
import { EmptyState } from "@/components/empty-state";
import { Pagination } from "@/components/pagination";
import { RestaurantCard } from "@/components/restaurant-cards";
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
  searchParams,
}: RestaurantsPageProps): Promise<Metadata> {
  const [resolvedParams, resolvedSearchParams] = await Promise.all([
    params,
    searchParams,
  ]);
  const { locale } = resolvedParams;
  const t = await getTranslations({ locale, namespace: "Restaurants" });
  const state = readRestaurantListState(resolvedSearchParams);

  // Même clé de cache que la page : un seul appel API par requête.
  // Une page au-delà de la borne API est un 404 web, pas un écran 500.
  const data = await getRestaurantList(state.apiQuery).catch(
    (error: unknown) => {
      if (isValidationErrorFor(error, "page")) {
        return null;
      }
      throw error;
    },
  );

  if (data === null) {
    notFound();
  }

  const canonical = restaurantListUrl({
    locale,
    params: state.params,
    page: data.meta.current_page,
  });
  const links = paginationLinks({
    locale,
    params: state.params,
    currentPage: data.meta.current_page,
    lastPage: data.meta.last_page,
  });
  const title = t("title");
  const description = t("list_subtitle");
  // Une page au-delà de la dernière est vide : jamais indexable.
  const outOfRange = data.meta.current_page > data.meta.last_page;
  const noindex = isFreshFilter(state.params.fresh) || outOfRange;

  return {
    ...publicPageMetadata({ title, description, canonical }),
    pagination: { previous: links.previous, next: links.next },
    ...(noindex ? { robots: { index: false, follow: true } } : {}),
  };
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
  const state = readRestaurantListState(resolvedSearchParams);

  const data = await getRestaurantList(state.apiQuery).catch(
    (error: unknown) => {
      if (isValidationErrorFor(error, "page")) {
        return null;
      }
      throw error;
    },
  );

  if (data === null) {
    notFound();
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
        params={state.params}
        prevLabel={t("prev")}
        nextLabel={t("next")}
        pageLabel={(page, pages) => t("page_of", { page, pages })}
      />
    </main>
  );
}
