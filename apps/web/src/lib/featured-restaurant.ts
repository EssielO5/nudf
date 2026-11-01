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
 * Restaurant vedette : le plus de coordonnées publiques, puis la meilleure
 * note, puis l'ordre de l'API. Le parcours est strictement déterministe.
 */
export function pickFeaturedRestaurant(
  restaurants: readonly Restaurant[],
): Restaurant | null {
  let best: Restaurant | null = null;
  let bestContacts = -1;
  let bestRating = Number.NEGATIVE_INFINITY;

  for (const restaurant of restaurants) {
    const contacts = publicContactCount(restaurant);
    const rating = restaurant.rating_average;
    const better =
      contacts > bestContacts ||
      (contacts === bestContacts && rating > bestRating);

    if (better) {
      best = restaurant;
      bestContacts = contacts;
      bestRating = rating;
    }
  }

  return best;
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

/**
 * Charge la vedette de l'accueil. Une erreur de l'API remonte à la page, qui
 * dégrade l'affichage sans inventer de donnée ; une erreur de menu seule est
 * absorbée pour garder la carte utile (description du restaurant).
 */
export const getHomeSpotlight = cache(
  async (): Promise<HomeSpotlight> => {
    const list = RestaurantListResponseSchema.parse(
      await apiGet("/restaurants", { fresh: 1, per_page: 100 }),
    );
    const restaurant = pickFeaturedRestaurant(list.data);

    if (restaurant === null) {
      return { freshMenuCount: list.meta.total, featured: null };
    }

    let menu: MenuResponse | null = null;
    try {
      menu = await getRestaurantMenu(restaurant.slug);
    } catch (error) {
      console.error(
        `Accueil : menu indisponible pour ${restaurant.slug}`,
        error,
      );
    }

    return {
      freshMenuCount: list.meta.total,
      featured: {
        restaurant,
        dishes: menu === null ? [] : selectFeaturedDishes(menu),
      },
    };
  },
);
