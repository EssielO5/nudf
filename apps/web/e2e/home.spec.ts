import { expect, test } from "@playwright/test";
import type { APIRequestContext } from "@playwright/test";

/**
 * Lot accueil vivant (#29, #30) : le compteur, la carte vedette et « La preuve
 * en 3 temps » sont branchés sur la fraîcheur réelle de l'API. Aucune valeur du
 * seed n'est figée : la liste `fresh=1`, le menu de la vedette et ses horaires
 * servent d'oracle.
 */
const API_URL =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

/** Même borne que `MAX_FEATURED_ATTEMPTS` du lib. */
const MAX_FEATURED_ATTEMPTS = 3;

interface ApiOpeningHoursDay {
  open: string | null;
  close: string | null;
}

interface ApiRestaurant {
  name: string;
  slug: string;
  description: string | null;
  city: string | null;
  cuisine_type: string | null;
  freshness_days: number | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  rating_average: number;
  opening_hours: Record<string, ApiOpeningHoursDay> | null;
}

interface ApiListResponse {
  data: ApiRestaurant[];
  meta: { total: number };
}

interface ApiDish {
  name: string;
  price: number;
  is_available: boolean;
  is_featured: boolean;
}

interface ApiMenuResponse {
  categories: Array<{ category: { name: string }; dishes: ApiDish[] }>;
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

/** Nombre de coordonnées publiques exploitables (téléphone, e-mail, adresse). */
function contactCount(restaurant: ApiRestaurant): number {
  return [restaurant.phone, restaurant.email, restaurant.address].filter(
    (value) => value !== null && value.trim() !== "",
  ).length;
}

/**
 * Classement de la règle du ticket : plus de coordonnées, puis meilleure note,
 * puis ordre de l'API (l'itération conserve le premier ex aequo).
 */
function rankRestaurants(
  restaurants: readonly ApiRestaurant[],
): ApiRestaurant[] {
  return restaurants
    .map((restaurant, index) => ({
      restaurant,
      index,
      contacts: contactCount(restaurant),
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

/**
 * Un seul plat disponible suffit : la sélection de la page déduplique en plus
 * par identifiant, ce qui ne change pas ce critère de saut.
 */
function hasAvailableDish(menu: ApiMenuResponse): boolean {
  return menu.categories.some(({ dishes }) =>
    dishes.some((dish) => dish.is_available),
  );
}

/**
 * Vedette attendue : le premier classé dont le menu expose au moins un plat
 * disponible, trois tables essayées au plus, puis le premier classé (B2).
 * Le test #29 garde la responsabilité du classement et du saut.
 */
async function expectedFeatured(
  request: APIRequestContext,
  restaurants: readonly ApiRestaurant[],
): Promise<ApiRestaurant | null> {
  const ranked = rankRestaurants(restaurants);

  for (const restaurant of ranked.slice(0, MAX_FEATURED_ATTEMPTS)) {
    try {
      const menu = await apiGet<ApiMenuResponse>(
        request,
        `/restaurants/${restaurant.slug}/menu`,
      );
      if (hasAvailableDish(menu)) {
        return restaurant;
      }
    } catch {
      // La page absorbe une erreur de menu table par table : l'oracle aussi.
    }
  }

  return ranked[0] ?? null;
}

/**
 * Adresse affichable attendue, sans répéter la ville déjà contenue (A4).
 * Oracle indépendant de `formatAddress`, qui garde son test Vitest.
 */
function addressLabel(
  address: string | null,
  city: string | null,
): string {
  const cleanAddress = address?.trim() ?? "";
  const cleanCity = city?.trim() ?? "";

  if (cleanAddress === "") {
    return cleanCity;
  }
  if (
    cleanCity === "" ||
    cleanAddress.toLowerCase().includes(cleanCity.toLowerCase())
  ) {
    return cleanAddress;
  }
  return `${cleanAddress}, ${cleanCity}`;
}

/** Clé `opening_hours` du jour, calculée à Cotonou (jamais fuseau serveur). */
function todayKey(): string {
  return new Intl.DateTimeFormat("fr-FR", {
    timeZone: "Africa/Porto-Novo",
    weekday: "long",
  })
    .format(new Date())
    .toLowerCase();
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

  const featured = await expectedFeatured(request, fresh.data);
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

  // Plats et prix lus depuis le menu réel : plats disponibles affichés, aucun
  // indisponible. Si aucune des tables essayées n'a de plat disponible, la page
  // retombe sur la description du restaurant : c'est ce fallback honnête que
  // le test vérifie, plutôt que d'exiger un plat qui n'existe pas.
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

  if (available.length === 0) {
    await expect(card).toContainText(
      featured.description ??
        "Le détail du menu n'est pas disponible pour le moment.",
    );
  } else {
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
  }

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
 * Structure de « La preuve en 3 temps » (#30) : header, ancre, section, ordre
 * des preuves et CTA. Aucune donnée fraîche n'est nécessaire, donc ce test ne
 * saute jamais sur un seed vide (C2).
 */
test("accueil : la preuve en 3 temps, structure de la section", async ({
  page,
}) => {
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
  await expect(section.getByRole("heading", { level: 3 })).toHaveText([
    "Un menu daté",
    "Un restaurateur qui confirme",
    "Une adresse où aller",
  ]);
  await expect(section.getByRole("listitem")).toHaveCount(3);

  // Le CTA principal mène à la liste filtrée sur la fraîcheur ; le secondaire
  // garde toutes les tables.
  const cta = section.getByRole("link", {
    name: "Voir les menus à jour",
    exact: true,
  });
  await expect(cta).toBeVisible();
  expect(await cta.getAttribute("href")).toBe("/fr/restaurants?fresh=1");

  const allCta = section.getByRole("link", {
    name: "Voir tous les restaurants",
    exact: true,
  });
  expect(await allCta.getAttribute("href")).toBe("/fr/restaurants");
});

/**
 * Données de « La preuve en 3 temps » (#30) : les trois preuves reprennent le
 * restaurant réellement affiché dans la carte vedette (B2), avec son plat, sa
 * date, son adresse sans doublon (A4), son contact et ses horaires du jour
 * (A1). Seul ce test dépend d'un menu frais.
 */
test("accueil : la preuve en 3 temps reprend les données du restaurant vedette", async ({
  page,
  request,
}) => {
  const fresh = await apiGet<ApiListResponse>(
    request,
    "/restaurants?fresh=1&per_page=100",
  );
  test.skip(
    fresh.meta.total === 0,
    "Seed sans menu frais : aucune vedette à prouver.",
  );

  await page.goto("/fr");

  const card = page.getByTestId("featured-card");
  await expect(card).toBeVisible();

  // La vedette est celle que la page affiche : le test ne rejoue pas la règle
  // de sélection, déjà couverte par les tests du lib et #29.
  const menuLink = card.getByRole("link", { name: "Voir le menu" });
  const href = await menuLink.getAttribute("href");
  const slug = (href ?? "").split("/").pop() ?? "";
  expect(slug).not.toBe("");

  const featured = fresh.data.find(
    (restaurant) => restaurant.slug === slug,
  );
  expect(featured).toBeDefined();
  if (featured === undefined) {
    return;
  }

  // Plat réel attendu en preuve 01 : le premier disponible, les plats mis en
  // avant puis la catégorie des plats devant les autres (stable).
  const menu = await apiGet<ApiMenuResponse>(
    request,
    `/restaurants/${slug}/menu`,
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

  const proofs = page
    .getByRole("region", { name: "La preuve en 3 temps" })
    .getByRole("listitem");
  await expect(proofs).toHaveCount(3);

  const days = featured.freshness_days;

  // Preuve 01 : le plat réel, son prix, la date de vérification.
  const menuProof = proofs.nth(0);
  if (dish !== undefined && days !== null) {
    await expect(menuProof).toContainText(featured.name);
    await expect(menuProof).toContainText(dish.name);
    await expect(menuProof).toContainText(priceLabel(dish.price));
    await expect(menuProof).toContainText(verifiedDateLabel(days));
  }

  // Preuve 02 : le restaurateur confirme, la date est publique.
  if (days !== null) {
    const ritualProof = proofs.nth(1);
    await expect(ritualProof).toContainText(featured.name);
    await expect(ritualProof).toContainText(verifiedDateLabel(days));
  }

  // Preuve 03 : la vedette est nommée, l'adresse ne répète pas la ville.
  const addressProof = proofs.nth(2);
  await expect(addressProof).toContainText(featured.name);

  const place = addressLabel(featured.address, featured.city);
  if (place !== "") {
    await expect(addressProof).toContainText(place);
  }
  if (
    featured.address !== null &&
    featured.city !== null &&
    featured.address
      .toLowerCase()
      .includes(featured.city.toLowerCase())
  ) {
    await expect(addressProof).not.toContainText(
      `${featured.address}, ${featured.city}`,
    );
  }

  // Contact : présent quand la donnée existe, jamais promis sinon (A3).
  const phone = featured.phone?.trim() ?? "";
  if (phone !== "") {
    await expect(addressProof).toContainText(phone);
  } else {
    await expect(addressProof).not.toContainText("Tél.");
    await expect(addressProof).not.toContainText("téléphone");
  }

  // Horaires du jour, lus dans `opening_hours` à Cotonou (A1). Même règle que
  // `formatTodayHours` : un jour non décrit ou une ligne incomplète ne conclut
  // ni ouvert ni fermé, et n'affiche donc aucun fragment.
  const todayHours = featured.opening_hours?.[todayKey()];
  if (todayHours === undefined) {
    await expect(addressProof).not.toContainText(/Ouvert|Fermé/);
  } else {
    const open = (todayHours.open ?? "").trim();
    const close = (todayHours.close ?? "").trim();

    if (open !== "" && close !== "") {
      await expect(addressProof).toContainText("Ouvert aujourd'hui");
    } else if (open === "" && close === "") {
      await expect(addressProof).toContainText("Fermé aujourd'hui");
    } else {
      await expect(addressProof).not.toContainText(/Ouvert|Fermé/);
    }
  }

  // Le lien de fiche accompagne la copie qui nomme la vedette.
  const detailLink = addressProof.getByRole("link", {
    name: "Voir sa fiche",
  });
  await expect(detailLink).toHaveCount(1);
  expect(await detailLink.getAttribute("href")).toBe(
    `/fr/restaurants/${slug}`,
  );

  // Le CTA mène à la liste filtrée, dont le total correspond à l'API.
  const cta = page.getByRole("link", {
    name: "Voir les menus à jour",
    exact: true,
  });
  expect(await cta.getAttribute("href")).toBe("/fr/restaurants?fresh=1");
  await cta.click();
  await expect(page).toHaveURL(/\/fr\/restaurants\?fresh=1$/);
  await expect(page.getByRole("status")).toHaveText(
    resultsLabel(fresh.meta.total),
  );
});
