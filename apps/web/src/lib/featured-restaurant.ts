import { cache } from "react";
import {
  RestaurantListResponseSchema,
  type Dish,
  type MenuResponse,
  type Restaurant,
} from "@nudf/shared-types";
import { apiGet } from "@/lib/api-client";
import { getRestaurantMenu } from "@/lib/restaurants";

/** Restaurant frais retenu pour la carte vedette et son menu disponible. */
export interface FeaturedRestaurant {
  restaurant: Restaurant;
  dishes: Dish[];
}

/**
 * Données de la carte vedette de l'accueil (#29).
 *
 * La liste vient du même filtre que le compteur (`fresh=1`), donc le chiffre
 * affiché et le restaurant retenu parlent de la même fraîcheur. Aucune valeur
 * du seed n'est figée ici : tout vient de l'API.
 */
export interface HomeSpotlight {
  freshMenuCount: number;
  featured: FeaturedRestaurant | null;
}

/** Nombre de coordonnées publiques exploitables (téléphone, e-mail, adresse). */
function publicContactCount(restaurant: Restaurant): number {
  return [restaurant.phone, restaurant.email, restaurant.address].filter(
    (value) => value !== null && value.trim() !== "",
  ).length;
}

/**
 * Ordre déterministe des tables : le plus de coordonnées publiques, puis la
 * meilleure note, puis l'ordre de l'API. Le premier ex aequo reste devant.
 */
export function rankRestaurants(
  restaurants: readonly Restaurant[],
): Restaurant[] {
  return restaurants
    .map((restaurant, index) => ({
      restaurant,
      index,
      contacts: publicContactCount(restaurant),
      rating: restaurant.rating_average,
    }))
    .sort(
      (left, right) =>
        right.contacts - left.contacts ||
        right.rating - left.rating ||
        left.index - right.index,
    )
    .map(({ restaurant }) => restaurant);
}

/** Restaurant en tête du classement déterministe. */
export function pickFeaturedRestaurant(
  restaurants: readonly Restaurant[],
): Restaurant | null {
  return rankRestaurants(restaurants)[0] ?? null;
}

function dishRank(dish: Dish, categoryName: string): number {
  if (dish.is_featured) {
    return 0;
  }
  // L'API n'expose pas de type de catégorie : « Plats » et « Plats principaux »
  // sont reconnus par leur libellé, sans confondre « Plateau ».
  if (/^plats?\b/i.test(categoryName.trim())) {
    return 1;
  }
  return 2;
}

/**
 * Jusqu'à trois plats disponibles : plats mis en avant, puis catégorie des
 * plats, puis le reste du menu. L'ordre de l'API départage les ex aequo.
 */
export function selectFeaturedDishes(menu: MenuResponse): Dish[] {
  const ranked = menu.categories.flatMap(({ category, dishes }) =>
    dishes.map((dish) => ({
      dish,
      rank: dishRank(dish, category.name),
    })),
  );

  ranked.sort((left, right) => left.rank - right.rank);

  const seen = new Set<number>();
  const selected: Dish[] = [];
  for (const { dish } of ranked) {
    if (!dish.is_available || seen.has(dish.id)) {
      continue;
    }
    seen.add(dish.id);
    selected.push(dish);
    if (selected.length === 3) {
      break;
    }
  }

  return selected;
}

/** Chargeur de menu injectable, pour tester la règle sans appel réseau. */
export type MenuLoader = (slug: string) => Promise<MenuResponse>;

/** Nombre maximal de tables fraîches essayées pour la carte « À la une ». */
export const MAX_FEATURED_ATTEMPTS = 3;

/**
 * Vedette de l'accueil : retient la première table du classement dont le menu
 * expose au moins un plat disponible (trois tables essayées au plus). Une
 * erreur de menu est absorbée table par table, le journal garde la cause.
 * Sans table exploitable, la première table reste affichée avec sa
 * description : aucune donnée n'est inventée.
 */
export async function resolveFeaturedRestaurant(
  ranked: readonly Restaurant[],
  loadMenu: MenuLoader,
): Promise<FeaturedRestaurant | null> {
  const first = ranked[0] ?? null;
  if (first === null) {
    return null;
  }

  for (const restaurant of ranked.slice(0, MAX_FEATURED_ATTEMPTS)) {
    try {
      const dishes = selectFeaturedDishes(await loadMenu(restaurant.slug));
      if (dishes.length > 0) {
        return { restaurant, dishes };
      }
    } catch (error) {
      console.error(
        `Accueil : menu indisponible pour ${restaurant.slug}`,
        error,
      );
    }
  }

  return { restaurant: first, dishes: [] };
}

/**
 * Charge la vedette de l'accueil. Une erreur de liste remonte à la page, qui
 * dégrade l'affichage sans inventer de donnée ; la règle de saut absorbe les
 * menus indisponibles ou vides.
 */
export const getHomeSpotlight = cache(
  async (): Promise<HomeSpotlight> => {
    const list = RestaurantListResponseSchema.parse(
      await apiGet("/restaurants", { fresh: 1, per_page: 100 }),
    );

    return {
      freshMenuCount: list.meta.total,
      featured: await resolveFeaturedRestaurant(
        rankRestaurants(list.data),
        getRestaurantMenu,
      ),
    };
  },
);
