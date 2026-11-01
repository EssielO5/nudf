import { expect, test } from "@playwright/test";
import type { APIRequestContext } from "@playwright/test";

/**
 * Lot accueil vivant (#29) : le compteur et la carte vedette sont branchés sur
 * la fraîcheur réelle de l'API. Aucune valeur du seed n'est figée : le test lit
 * la liste `fresh=1` et le menu du restaurant vedette avant d'ouvrir la page.
 */
const API_URL =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

interface ApiRestaurant {
  name: string;
  slug: string;
  city: string | null;
  cuisine_type: string | null;
  freshness_days: number | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  rating_average: number;
}

interface ApiListResponse {
  data: ApiRestaurant[];
  meta: { total: number };
}

interface ApiDish {
  name: string;
  price: number;
  is_available: boolean;
}

interface ApiMenuResponse {
  categories: Array<{ dishes: ApiDish[] }>;
}

async function apiGet<T>(
  request: APIRequestContext,
  path: string,
): Promise<T> {
  const response = await request.get(`${API_URL}/api/v1${path}`);
  expect(response.ok()).toBeTruthy();
  return (await response.json()) as T;
}

/** Libellé attendu du compteur (ICU fr : zéro, un, plusieurs). */
function counterLabel(total: number): string {
  if (total === 0) {
    return "Aucun menu vérifié cette semaine";
  }
  if (total === 1) {
    return "1 menu vérifié cette semaine";
  }
  return `${total} menus vérifiés cette semaine`;
}

/** Centimes XOF → "2 500 FCFA" (même format que l'écran). */
function priceLabel(centimes: number): string {
  return `${new Intl.NumberFormat("fr-FR").format(centimes / 100)} FCFA`;
}

/** Nombre de coordonnées publiques exploitables (téléphone, e-mail, adresse). */
function contactCount(restaurant: ApiRestaurant): number {
  return [restaurant.phone, restaurant.email, restaurant.address].filter(
    (value) => value !== null && value.trim() !== "",
  ).length;
}

/**
 * Oracle de la règle du ticket : plus de coordonnées, puis meilleure note,
 * puis ordre de l'API (l'itération conserve le premier ex aequo).
 */
function expectedFeatured(
  restaurants: readonly ApiRestaurant[],
): ApiRestaurant | null {
  let best: ApiRestaurant | null = null;
  let bestContacts = -1;
  let bestRating = Number.NEGATIVE_INFINITY;

  for (const restaurant of restaurants) {
    const contacts = contactCount(restaurant);
    const better =
      contacts > bestContacts ||
      (contacts === bestContacts && restaurant.rating_average > bestRating);

    if (better) {
      best = restaurant;
      bestContacts = contacts;
      bestRating = restaurant.rating_average;
    }
  }

  return best;
}

test("accueil : compteur et carte vedette branchés sur la fraîcheur", async ({
  page,
  request,
}) => {
  const fresh = await apiGet<ApiListResponse>(
    request,
    "/restaurants?fresh=1&per_page=100",
  );
  const freshSlugs = fresh.data.map((restaurant) => restaurant.slug);

  test.skip(
    fresh.meta.total === 0,
    "Seed sans menu frais : la carte vedette ne peut pas être testée.",
  );
  expect(freshSlugs.length).toBeGreaterThan(0);

  await page.goto("/fr");

  const counter = page.getByTestId("fresh-counter");
  await expect(counter).toHaveText(counterLabel(fresh.meta.total));

  const card = page.getByTestId("featured-card");
  await expect(card).toBeVisible();

  const menuLink = card.getByRole("link", { name: "Voir le menu" });
  const href = await menuLink.getAttribute("href");
  expect(href).not.toBeNull();

  const slug = (href ?? "").split("/").pop() ?? "";
  expect(freshSlugs).toContain(slug);

  const featured = expectedFeatured(fresh.data);
  expect(featured).not.toBeNull();
  if (featured === null) {
    return;
  }
  expect(slug).toBe(featured.slug);

  await expect(
    card.getByRole("heading", { name: featured.name }),
  ).toBeVisible();
  if (featured.city !== null) {
    await expect(card).toContainText(featured.city);
  }
  if (featured.cuisine_type !== null) {
    await expect(card).toContainText(featured.cuisine_type);
  }

  // Plats et prix lus depuis le menu réel : au moins un plat, aucun indisponible.
  const menu = await apiGet<ApiMenuResponse>(
    request,
    `/restaurants/${slug}/menu`,
  );
  const available = menu.categories.flatMap(({ dishes }) =>
    dishes.filter((dish) => dish.is_available),
  );
  const unavailable = menu.categories.flatMap(({ dishes }) =>
    dishes.filter((dish) => !dish.is_available),
  );
  expect(available.length).toBeGreaterThan(0);

  let shownDishes = 0;
  for (const dish of available) {
    if ((await card.getByText(dish.name, { exact: true }).count()) > 0) {
      shownDishes += 1;
      await expect(
        card.getByText(priceLabel(dish.price), { exact: true }).first(),
      ).toBeVisible();
    }
  }
  expect(shownDishes).toBeGreaterThan(0);

  for (const dish of unavailable) {
    await expect(card.getByText(dish.name, { exact: true })).toHaveCount(0);
  }

  // La carte mène à la fiche du restaurant frais.
  await menuLink.click();
  await expect(page).toHaveURL(
    new RegExp(`/fr/restaurants/${slug}$`),
  );
  await expect(
    page.getByRole("heading", { level: 1, name: featured.name }),
  ).toBeVisible();
});
