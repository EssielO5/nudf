import { expect, test } from "@playwright/test";
import type { APIRequestContext, Page } from "@playwright/test";
import { clearApiCache, runApiTinker } from "./api-bootstrap";
import { API_URL } from "./config";

/**
 * Variantes visuelles du catalogue (#50).
 * Seam : navigateur réel, API réelle et seed de démonstration. Chaque variante
 * est retrouvée via l'API (source de vérité), pas via l'ordre du fichier de
 * seed. Les cas limites modifient un plat puis le restaurent.
 */

const CARD_VARIANTS = ["standard", "featured", "compact"] as const;
const MENU_VARIANTS = ["sections", "columns", "accordion"] as const;

/** Plafond de la page web (pagination.ts), l'API accepte jusqu'à 100. */
const WEB_PER_PAGE = 24;

interface ApiRestaurant {
  slug: string;
  name: string;
  card_variant: string;
  menu_variant: string;
}

interface ApiListResponse {
  data: ApiRestaurant[];
}

interface ApiMenuResponse {
  categories: Array<{
    category: { id: number; name: string };
    dishes: Array<{
      id: number;
      name: string;
      description: string | null;
    }>;
  }>;
}

test.beforeEach(() => {
  clearApiCache();
});

async function apiRestaurants(
  request: APIRequestContext,
): Promise<ApiRestaurant[]> {
  const response = await request.get(
    `${API_URL}/api/v1/restaurants?per_page=100`,
  );
  expect(response.ok()).toBeTruthy();
  return ((await response.json()) as ApiListResponse).data;
}

async function apiMenu(
  request: APIRequestContext,
  slug: string,
): Promise<ApiMenuResponse> {
  const response = await request.get(
    `${API_URL}/api/v1/restaurants/${slug}/menu`,
  );
  expect(response.ok()).toBeTruthy();
  return (await response.json()) as ApiMenuResponse;
}

function pickVariant(
  restaurants: ApiRestaurant[],
  key: "card_variant" | "menu_variant",
  variant: string,
): ApiRestaurant {
  const found = restaurants.find((restaurant) => restaurant[key] === variant);
  if (found === undefined) {
    throw new Error(`Aucun restaurant de démonstration avec ${key}=${variant}.`);
  }
  return found;
}

function pickSlug(restaurants: ApiRestaurant[], slug: string): ApiRestaurant {
  const found = restaurants.find((restaurant) => restaurant.slug === slug);
  if (found === undefined) {
    throw new Error(`Restaurant ${slug} absent du seed.`);
  }
  return found;
}

/**
 * La page web plafonne `per_page` à 24. La variante peut vivre au-delà de la
 * première page : on calcule la page qui la contient dans l'ordre de l'API.
 */
function pageForRestaurant(
  restaurants: ApiRestaurant[],
  restaurant: ApiRestaurant,
): number {
  const index = restaurants.indexOf(restaurant);
  if (index < 0) {
    throw new Error(`Restaurant ${restaurant.slug} absent de la liste API.`);
  }
  return Math.floor(index / WEB_PER_PAGE) + 1;
}

function variantCard(
  page: Page,
  variant: string,
  slug: string,
) {
  return page.locator(
    `main a[data-card-variant="${variant}"][href$="/restaurants/${slug}"]`,
  );
}

async function horizontalOverflow(page: Page): Promise<number> {
  return page.evaluate(
    () =>
      Math.max(
        document.documentElement.scrollWidth,
        document.body.scrollWidth,
      ) - document.documentElement.clientWidth,
  );
}

/**
 * Change la description d'un plat par son identifiant. La valeur traverse en
 * base64 : aucun échappement de shell ou de PHP n'est laissé au hasard.
 */
function setDishDescription(dishId: number, description: string | null): void {
  const value =
    description === null
      ? "null"
      : `base64_decode('${Buffer.from(description, "utf8").toString("base64")}')`;

  runApiTinker(
    `App\\Models\\Dish::whereKey(${dishId})->update(['description' => ${value}]);`,
  );
}

for (const variant of CARD_VARIANTS) {
  test(`fiche ${variant} : rendue dans la liste`, async ({ page, request }) => {
    const restaurants = await apiRestaurants(request);
    const restaurant = pickVariant(restaurants, "card_variant", variant);
    const pageNumber = pageForRestaurant(restaurants, restaurant);

    await page.goto(`/fr/restaurants?per_page=24&page=${pageNumber}`);

    const card = variantCard(page, variant, restaurant.slug);
    await expect(card).toBeVisible();
    await expect(card).toContainText(restaurant.name);
  });

  test(`fiche ${variant} : activable au clavier`, async ({ page, request }) => {
    const restaurants = await apiRestaurants(request);
    const restaurant = pickVariant(restaurants, "card_variant", variant);
    const pageNumber = pageForRestaurant(restaurants, restaurant);

    await page.goto(`/fr/restaurants?per_page=24&page=${pageNumber}`);
    await page.waitForLoadState("networkidle");

    const card = variantCard(page, variant, restaurant.slug);
    await card.focus();
    await expect(card).toBeFocused();

    await page.keyboard.press("Enter");

    await expect(page).toHaveURL(
      new RegExp(`/fr/restaurants/${restaurant.slug}$`),
    );
  });
}

for (const variant of MENU_VARIANTS) {
  test(`menu ${variant} : rendu sur une fiche`, async ({ page, request }) => {
    const restaurant = pickVariant(
      await apiRestaurants(request),
      "menu_variant",
      variant,
    );

    await page.goto(`/fr/restaurants/${restaurant.slug}`);

    await expect(
      page.locator(`[data-menu-variant="${variant}"]`),
    ).toBeVisible();
    await expect(
      page.getByRole("heading", { name: "Menu", level: 2 }),
    ).toBeVisible();
    await expect(page.getByRole("heading", { name: restaurant.name })).toBeVisible();
  });

  test(`menu ${variant} : accessible au clavier`, async ({
    page,
    request,
  }) => {
    const restaurant = pickVariant(
      await apiRestaurants(request),
      "menu_variant",
      variant,
    );

    await page.goto(`/fr/restaurants/${restaurant.slug}`);

    if (variant === "accordion") {
      const details = page
        .locator('[data-menu-variant="accordion"] details')
        .first();
      const summary = details.locator("summary");

      await expect(details).toHaveJSProperty("open", true);
      await summary.focus();
      await expect(summary).toBeFocused();

      await page.keyboard.press("Enter");
      await expect(details).toHaveJSProperty("open", false);

      await page.keyboard.press("Enter");
      await expect(details).toHaveJSProperty("open", true);
      return;
    }

    const link = page.locator(`[data-menu-variant="${variant}"] nav a`).first();
    await link.focus();
    await expect(link).toBeFocused();

    await page.keyboard.press("Enter");

    await expect(page).toHaveURL(/#cat-\d+$/);
  });
}

test("mobile : aucune variante de fiche ou de menu ne déborde", async ({
  page,
  request,
}) => {
  const restaurants = await apiRestaurants(request);
  const cardPages = CARD_VARIANTS.map((variant) => {
    const restaurant = pickVariant(restaurants, "card_variant", variant);
    return `/fr/restaurants?per_page=24&page=${pageForRestaurant(restaurants, restaurant)}`;
  });
  const menuPages = MENU_VARIANTS.map(
    (variant) =>
      `/fr/restaurants/${pickVariant(restaurants, "menu_variant", variant).slug}`,
  );

  await page.setViewportSize({ width: 360, height: 740 });

  for (const path of [...cardPages, ...menuPages]) {
    await page.goto(path);
    expect(
      await horizontalOverflow(page),
      `Débordement horizontal sur ${path}`,
    ).toBeLessThanOrEqual(1);
  }
});

test("préférence mouvement réduit : les fiches ne se déplacent pas", async ({
  page,
  request,
}) => {
  const restaurants = await apiRestaurants(request);
  await page.emulateMedia({ reducedMotion: "reduce" });

  for (const variant of CARD_VARIANTS) {
    const restaurant = pickVariant(restaurants, "card_variant", variant);
    const pageNumber = pageForRestaurant(restaurants, restaurant);

    await page.goto(`/fr/restaurants?per_page=24&page=${pageNumber}`);
    const card = variantCard(page, variant, restaurant.slug);
    await expect(card).toBeVisible();
    await card.hover();

    const translateY = await card.evaluate((element) => {
      const transform = getComputedStyle(element).transform;
      return transform === "none"
        ? 0
        : new DOMMatrixReadOnly(transform).m42;
    });
    expect(
      Math.abs(translateY),
      `Translation résiduelle pour la fiche ${variant}`,
    ).toBe(0);
  }
});

test("sécurité : une balise HTML de plat reste du texte échappé", async ({
  page,
  request,
}) => {
  const restaurants = await apiRestaurants(request);
  const restaurant = pickSlug(restaurants, "la-terrace-du-fleuve");
  const menu = await apiMenu(request, restaurant.slug);
  const dish = menu.categories[0]?.dishes[0];
  expect(dish).toBeDefined();
  if (dish === undefined) {
    return;
  }

  const payload =
    '<img src=x onerror="window.__xss=1"> <script>window.__xss=2</script>';

  try {
    setDishDescription(dish.id, payload);

    await page.goto(`/fr/restaurants/${restaurant.slug}`);

    await expect(page.getByText(payload, { exact: true })).toBeVisible();
    await expect(page.locator('img[src="x"]')).toHaveCount(0);
    expect(
      await page.evaluate(
        () => (window as unknown as { __xss?: number }).__xss,
      ),
    ).toBeUndefined();
  } finally {
    setDishDescription(dish.id, dish.description);
  }
});

test("sécurité : un contenu très long ne casse pas la largeur mobile", async ({
  page,
  request,
}) => {
  const restaurants = await apiRestaurants(request);
  const restaurant = pickSlug(restaurants, "sushi-porto");
  const menu = await apiMenu(request, restaurant.slug);
  const dish = menu.categories[0]?.dishes[0];
  expect(dish).toBeDefined();
  if (dish === undefined) {
    return;
  }

  const longWord = `Long${"A".repeat(400)}`;

  try {
    setDishDescription(dish.id, longWord);

    await page.setViewportSize({ width: 360, height: 740 });
    await page.goto(`/fr/restaurants/${restaurant.slug}`);

    await expect(page.getByText(longWord, { exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBeLessThanOrEqual(1);
  } finally {
    setDishDescription(dish.id, dish.description);
  }
});
