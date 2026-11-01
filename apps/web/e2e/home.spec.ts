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

/** Libellé de la liste (ICU fr : un, plusieurs). */
function resultsLabel(total: number): string {
  return total === 1
    ? "1 restaurant trouvé"
    : `${total} restaurants trouvés`;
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

/**
 * Lot accueil vivant (#30) : la section « La preuve en 3 temps » remplace
 * « Comment ça marche ». Trois preuves ordonnées, nourries du restaurant
 * vedette quand il existe, copie générique honnête sinon. Aucune valeur du
 * seed n'est figée : la liste `fresh=1` et le menu du vedette servent
 * d'oracle.
 */
test("accueil : la preuve en 3 temps affiche le restaurant vedette", async ({
  page,
  request,
}) => {
  const fresh = await apiGet<ApiListResponse>(
    request,
    "/restaurants?fresh=1&per_page=100",
  );
  test.skip(
    fresh.meta.total === 0,
    "Seed sans menu frais : la section ne peut pas afficher de vedette.",
  );
  expect(fresh.data.length).toBeGreaterThan(0);

  const featured = expectedFeatured(fresh.data);
  expect(featured).not.toBeNull();
  if (featured === null) {
    return;
  }

  // Plat réel affiché en preuve 01 : le premier disponible, les plats mis
  // en avant puis la catégorie des plats devant les autres (stable).
  const menu = await apiGet<ApiMenuResponse>(
    request,
    `/restaurants/${featured.slug}/menu`,
  );
  const available = menu.categories
    .flatMap((entry) =>
      entry.dishes.map((dish) => ({
        dish,
        rank: dish.is_featured
          ? 0
          : /^plats?\b/i.test(entry.category.name.trim())
            ? 1
            : 2,
      })),
    )
    .filter((entry) => entry.dish.is_available)
    .sort((left, right) => left.rank - right.rank);
  const dish = available[0]?.dish;
  test.skip(
    dish === undefined,
    "Menu du vedette sans plat disponible : la preuve 01 reste générique.",
  );

  await page.goto("/fr");

  // Le lien du header mène à l'ancre de la section.
  const navProof = page.getByRole("link", { name: "La preuve", exact: true });
  await expect(navProof).toHaveCount(1);
  expect(await navProof.getAttribute("href")).toBe("/fr#preuve");
  await navProof.click();
  await expect(page).toHaveURL(/\/fr#preuve$/);

  const section = page.getByRole("region", { name: "La preuve en 3 temps" });
  await expect(section).toBeVisible();
  await expect(
    section.getByRole("heading", { level: 2, name: "La preuve en 3 temps." }),
  ).toBeVisible();

  // Trois preuves h3, dans cet ordre.
  const proofHeadings = section.getByRole("heading", { level: 3 });
  await expect(proofHeadings).toHaveText([
    "Un menu daté",
    "Un restaurateur qui confirme",
    "Une adresse où aller",
  ]);

  const proofs = section.getByRole("listitem");
  await expect(proofs).toHaveCount(3);

  /**
   * Fragment « Vérifié » portant la date publique (ICU fr : jour(s)).
   * `freshness_days` vient de l'API, jamais du seed figé.
   */
  function verifiedDateLabel(days: number): string {
    if (days === 0) {
      return "Vérifié aujourd'hui";
    }
    return `Vérifié il y a ${new Intl.NumberFormat("fr-FR").format(days)} jour${days > 1 ? "s" : ""}`;
  }

  // Preuve 01 : le plat réel, son prix, la date de vérification.
  const menuProof = proofs.nth(0);
  await expect(menuProof).toContainText(featured.name);
  if (dish !== undefined) {
    await expect(menuProof).toContainText(dish.name);
    await expect(menuProof).toContainText(priceLabel(dish.price));
  }
  const days = featured.freshness_days;
  expect(days).not.toBeNull();
  if (days !== null) {
    await expect(menuProof).toContainText(verifiedDateLabel(days));
  }

  // Preuve 02 : le restaurateur confirme, la date est publique.
  const ritualProof = proofs.nth(1);
  await expect(ritualProof).toContainText(featured.name);
  if (days !== null) {
    await expect(ritualProof).toContainText(verifiedDateLabel(days));
  }

  // Preuve 03 : l'adresse où aller, avec le lien vers la fiche.
  const place = [featured.city, featured.address].filter(
    (value) => value !== null && value.trim() !== "",
  );
  const addressProof = proofs.nth(2);
  if (place.length > 0) {
    for (const value of place) {
      await expect(addressProof).toContainText(value);
    }
  }
  if (featured.phone !== null && featured.phone.trim() !== "") {
    await expect(addressProof).toContainText(featured.phone);
  }
  const detailLink = addressProof.getByRole("link", {
    name: "Voir sa fiche",
  });
  await expect(detailLink).toHaveCount(1);
  expect(await detailLink.getAttribute("href")).toBe(
    `/fr/restaurants/${featured.slug}`,
  );

  // Le CTA mène à la liste filtrée, dont le total correspond à l'API.
  const cta = page.getByRole("link", {
    name: "Voir les menus à jour",
    exact: true,
  });
  const ctaHref = await cta.getAttribute("href");
  expect(ctaHref).toBe("/fr/restaurants?fresh=1");
  await cta.click();
  await expect(page).toHaveURL(/\/fr\/restaurants\?fresh=1$/);
  await expect(page.getByRole("status")).toHaveText(
    resultsLabel(fresh.meta.total),
  );
});
