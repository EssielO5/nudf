import { cache } from "react";
import { unstable_cache } from "next/cache";
import {
  MenuResponseSchema,
  RestaurantDetailResponseSchema,
  RestaurantListResponseSchema,
} from "@nudf/shared-types";
import { apiGet } from "@/lib/api-client";
import type { SitemapRestaurant } from "@/lib/sitemap";

/**
 * Fiche d'un restaurant, chargée au plus une fois par requête.
 *
 * `generateMetadata` et la page lisent tous deux la fiche ; sans ce cache
 * React, chaque visite compterait deux vues côté API (ADR-013).
 */
export const getRestaurantDetail = cache(async (slug: string) =>
  RestaurantDetailResponseSchema.parse(
    await apiGet(`/restaurants/${encodeURIComponent(slug)}`),
  ),
);

/** Menu d'un restaurant, chargé au plus une fois par requête. */
export const getRestaurantMenu = cache(async (slug: string) =>
  MenuResponseSchema.parse(
    await apiGet(`/restaurants/${encodeURIComponent(slug)}/menu`),
  ),
);

/**
 * Liste des restaurants, chargée au plus une fois par requête.
 *
 * La clé est la requête API sérialisée (`?…`, cf. `readRestaurantListState`) :
 * `generateMetadata` et la page lisent alors la même réponse, y compris les
 * métadonnées de pagination, sans doubler l'appel API.
 */
export const getRestaurantList = cache(async (apiQuery: string) =>
  RestaurantListResponseSchema.parse(
    await apiGet(`/restaurants${apiQuery}`),
  ),
);

const SITEMAP_PER_PAGE = 100;
const SITEMAP_MAX_PAGES = 50;

/**
 * Restaurants actifs pour le sitemap (#46). L'API ne liste que les fiches
 * actives ; on parcourt les pages dans un ordre stable, avec une borne dure
 * pour qu'une réponse aberrante ne boucle jamais.
 *
 * Cache de 5 minutes : un crawler ne doit pas pouvoir consommer le throttle
 * API (300 lectures publiques par minute, ticket #54) à chaque hit de
 * `/sitemap.xml`.
 */
export const getSitemapRestaurants = unstable_cache(
  async (): Promise<SitemapRestaurant[]> => {
    const restaurants: SitemapRestaurant[] = [];

    for (let page = 1; page <= SITEMAP_MAX_PAGES; page += 1) {
      const data = RestaurantListResponseSchema.parse(
        await apiGet("/restaurants", {
          per_page: SITEMAP_PER_PAGE,
          page,
          sort: "name",
        }),
      );

      for (const restaurant of data.data) {
        restaurants.push({
          slug: restaurant.slug,
          menu_updated_at: restaurant.menu_updated_at,
        });
      }

      if (data.meta.current_page >= data.meta.last_page) {
        return restaurants;
      }

      if (page === SITEMAP_MAX_PAGES) {
        console.error(
          `Sitemap : plus de ${SITEMAP_MAX_PAGES * SITEMAP_PER_PAGE} fiches, liste tronquée.`,
        );
      }
    }

    return restaurants;
  },
  ["sitemap-restaurants"],
  { revalidate: 300, tags: ["sitemap-restaurants"] },
);
