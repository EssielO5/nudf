import { execFileSync } from "node:child_process";
import { existsSync } from "node:fs";
import path from "node:path";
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

/** Racine du monorepo, que le test soit lancé depuis `apps/web` ou la racine. */
function repoRoot(): string {
  let current = process.cwd();

  for (;;) {
    if (existsSync(path.join(current, "docker-compose.yml"))) {
      return current;
    }

    const parent = path.dirname(current);
    if (parent === current) {
      throw new Error("Racine du monorepo introuvable (docker-compose.yml).");
    }
    current = parent;
  }
}

test.beforeEach(() => {
  // Hygiène de quota : les fetches SSR et API de la suite partagent l'IP du
  // serveur Next sous throttle `api` (60 req/min, prouvé : 70 appels rafale =
  // 33×429). On repart de zéro avant chaque test pour que chacun mesure son
  // périmètre, pas le quota des précédents (même purge que restaurateur,
  // #39). Le contrôle du 429 lui-même est verrouillé côté API (PHPUnit).
  execFileSync("docker", ["compose", "exec", "-T", "api", "php", "artisan", "cache:clear"], {
    cwd: repoRoot(),
    encoding: "utf8",
  });
});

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
 * Finition carnet de quartier (#31) : à 360 px, la page ne déborde pas
 * horizontalement et chaque action visible reste dans la fenêtre avec une
 * cible tactile d'au moins 44 px (PRODUCT.md, WCAG 2.2 AA).
 */
test("accueil mobile 360 : pas de débordement, actions complètes, cibles 44 px", async ({
  page,
}) => {
  await page.setViewportSize({ width: 360, height: 740 });
  await page.goto("/fr");

  await expect(
    page.getByRole("heading", { level: 1, name: "Cotonou a bon goût." }),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Autour de moi" }),
  ).toBeVisible();
  await expect(page.getByRole("button", { name: "Chercher" })).toBeVisible();

  const section = page.getByRole("region", { name: "La preuve en 3 temps" });
  await section.scrollIntoViewIfNeeded();
  await expect(section.getByRole("listitem")).toHaveCount(3);
  await expect(
    page.getByRole("link", { name: "Voir les menus à jour", exact: true }),
  ).toBeVisible();

  // Aucun débordement horizontal du document.
  const width = await page.evaluate(() => ({
    client: document.documentElement.clientWidth,
    scroll: document.documentElement.scrollWidth,
    body: document.body.scrollWidth,
  }));
  expect(width.scroll).toBeLessThanOrEqual(width.client);
  expect(width.body).toBeLessThanOrEqual(width.client);

  // Toutes les actions visibles : dans la fenêtre et assez grandes au doigt.
  const tooSmall = await page.evaluate(() => {
    const viewportWidth = document.documentElement.clientWidth;

    return Array.from(
      document.querySelectorAll<HTMLElement>("a[href], button"),
    )
      .filter((element) => element.offsetParent !== null)
      .map((element) => {
        const rect = element.getBoundingClientRect();
        return {
          label: (element.getAttribute("aria-label") ?? element.textContent ?? "")
            .trim()
            .replace(/\s+/g, " ")
            .slice(0, 40),
          width: Math.round(rect.width),
          height: Math.round(rect.height),
          left: Math.round(rect.left),
          right: Math.round(rect.right),
        };
      })
      .filter(
        (action) =>
          action.height < 44 ||
          action.width < 44 ||
          action.left < -1 ||
          action.right > viewportWidth + 1,
      );
  });
  expect(tooSmall).toEqual([]);
});

/**
 * Carnet de quartier (#31) : la carte vedette porte son tampon de vérification
 * et la preuve s'appuie sur une photo de démonstration assumée. Le mouvement
 * n'existe que si le navigateur sait le faire, sans jamais masquer le contenu.
 */
test("accueil : tampon, photo de preuve et révélation légère", async ({
  page,
  request,
}) => {
  const fresh = await apiGet<ApiListResponse>(
    request,
    "/restaurants?fresh=1&per_page=100",
  );
  test.skip(
    fresh.meta.total === 0,
    "Seed sans menu frais : aucune carte vedette à tamponner.",
  );

  await page.goto("/fr");

  const card = page.getByTestId("featured-card");
  await expect(card).toBeVisible();

  const stamp = card.getByTestId("featured-stamp");
  await expect(stamp).toBeVisible();
  await expect(stamp).toHaveAttribute("aria-label", /^Vérifié /);
  await expect(stamp).toContainText("Vérifié");
  // Nom accessible et texte visible disent la même chose (mêmes messages i18n).
  // Le `uppercase` CSS majuscule le texte rendu : la comparaison ignore la casse.
  const stampVisibleText = (await stamp.innerText()).replace(/\s+/g, " ").trim();
  const stampAccessibleName = (await stamp.getAttribute("aria-label")) ?? "";
  expect(stampAccessibleName.toLowerCase()).toBe(stampVisibleText.toLowerCase());

  const section = page.getByRole("region", { name: "La preuve en 3 temps" });
  const photo = section.getByTestId("proof-photo").locator("img");
  await expect(photo).toBeVisible();
  expect((await photo.getAttribute("alt"))?.trim().length).toBeGreaterThan(0);
  await expect(section).toContainText("Photo de démonstration");

  const reveals = page.locator("[data-reveal]");
  expect(await reveals.count()).toBeGreaterThan(0);

  const supportsScrollTimeline = await page.evaluate(() =>
    CSS.supports("animation-timeline: view()"),
  );
  if (supportsScrollTimeline) {
    // La révélation est portée par la CSS : pas de script dédié.
    const name = await reveals
      .first()
      .evaluate((element) => getComputedStyle(element).animationName);
    expect(name).toBe("reveal-up");
  }
});

/**
 * Accessibilité (#31) : prefers-reduced-motion supprime la révélation et le
 * contenu reste pleinement lisible, sans translation ni fondu.
 */
test("accueil : prefers-reduced-motion supprime le mouvement", async ({
  page,
}) => {
  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.goto("/fr");

  const section = page.getByRole("region", { name: "La preuve en 3 temps" });
  await section.scrollIntoViewIfNeeded();
  await expect(section.getByRole("listitem")).toHaveCount(3);

  const reveals = page.locator("[data-reveal]");
  expect(await reveals.count()).toBeGreaterThan(0);

  const styles = await reveals.evaluateAll((elements) =>
    elements.map((element) => {
      const style = getComputedStyle(element);
      return {
        animationName: style.animationName,
        opacity: style.opacity,
        transform: style.transform,
      };
    }),
  );

  for (const style of styles) {
    expect(style.animationName).toBe("none");
    expect(style.opacity).toBe("1");
    expect(["none", "matrix(1, 0, 0, 1, 0, 0)"]).toContain(style.transform);
  }
});

/**
 * Accessibilité (#31) : un seul h1, des textes alternatifs honnêtes (ou
 * décoratifs), des actions nommées et un focus clavier visible.
 */
test("accueil : hiérarchie, textes alternatifs et focus visible", async ({
  page,
}) => {
  await page.goto("/fr");

  await expect(page.getByRole("heading", { level: 1 })).toHaveCount(1);

  const imagesWithoutAlt = await page.evaluate(() =>
    Array.from(document.images)
      .filter((image) => image.getAttribute("alt") === null)
      .map((image) => image.currentSrc),
  );
  expect(imagesWithoutAlt).toEqual([]);

  const unnamedActions = await page.evaluate(() =>
    Array.from(document.querySelectorAll<HTMLElement>("a[href], button"))
      .filter((element) => element.offsetParent !== null)
      .filter(
        (element) =>
          (
            element.getAttribute("aria-label") ??
            element.textContent ??
            ""
          ).trim() === "",
      )
      .map((element) => element.outerHTML.slice(0, 120)),
  );
  expect(unnamedActions).toEqual([]);

  await page.keyboard.press("Tab");
  const focus = await page.evaluate(() => {
    const element = document.activeElement;
    if (element === null) {
      return null;
    }
    const style = getComputedStyle(element);
    return {
      tag: element.tagName,
      outlineStyle: style.outlineStyle,
      outlineWidth: Number.parseFloat(style.outlineWidth),
    };
  });

  expect(focus).not.toBeNull();
  expect(focus?.outlineStyle).not.toBe("none");
  expect(focus?.outlineWidth ?? 0).toBeGreaterThanOrEqual(2);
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
