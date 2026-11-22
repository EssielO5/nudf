import { expect, test } from "@playwright/test";
import type { APIRequestContext, Page } from "@playwright/test";
import { clearApiCache } from "./api-bootstrap";
import { expectNotStorable } from "./cache-contract";
import { API_URL } from "./config";

/**
 * Lot réparations MVP (T2) : les 5 scénarios de la liste #7.
 * Seam le plus haut : navigateur réel + API réelle (seed 50 restaurants).
 * Prérequis : API sur :8000 et `next start` sur :3000.
 */

test.beforeEach(() => {
  // Hygiène de quota : les fetches SSR et API de la suite partagent l'IP du
  // serveur Next sous throttle `api` (60 req/min, prouvé : 70 appels rafale =
  // 33×429). On repart de zéro avant chaque test pour que chacun mesure son
  // périmètre, pas le quota des précédents (même purge que restaurateur,
  // #39). Le contrôle du 429 lui-même est verrouillé côté API (PHPUnit).
  clearApiCache();
});

/** Cartes de la liste uniquement (le header et le footer sont hors `main`). */
function cards(page: Page) {
  return page.locator('main a[href*="/restaurants/"]');
}

interface ApiRestaurant {
  name: string;
  freshness_days: number | null;
}

interface ApiListResponse {
  data: ApiRestaurant[];
  meta: { total: number };
}

/** Liste renvoyée par l'API (contrat inchangé, cf. endpoints-v1.md §2). */
async function apiList(
  request: APIRequestContext,
  query: string,
): Promise<ApiListResponse> {
  const response = await request.get(
    `${API_URL}/api/v1/restaurants?${query}`,
  );
  expect(response.ok()).toBeTruthy();
  return (await response.json()) as ApiListResponse;
}

/** Libellé attendu du compteur (ICU fr : 0 et 1 au singulier). */
function resultsLabel(total: number): string {
  return total > 1
    ? `${total} restaurants trouvés`
    : `${total} restaurant trouvé`;
}

/** Nom de restaurant en RegExp littérale (accents et apostrophes compris). */
function namePattern(name: string): RegExp {
  return new RegExp(name.replace(/[.*+?^${}()|[\]\\]/g, "\\$&"));
}

test("liste : filtre cuisine Béninoise (9 résultats)", async ({ page }) => {
  await page.goto(
    `/fr/restaurants?cuisine_type=${encodeURIComponent("Béninoise")}`,
  );

  await expect(page.getByRole("status")).toHaveText(resultsLabel(9));
  await expect(page.getByRole("link", { name: /Le Palais Béninois/ })).toBeVisible();
  await expect(page.getByRole("link", { name: /Le Petit Baobab/ })).toBeVisible();
  await expect(page.getByRole("link", { name: /Chez Maman Bénin/ })).toBeVisible();
});

test("liste : filtre prix 1 puis état vide", async ({ page }) => {
  await page.goto("/fr/restaurants?price_range=1");

  await expect(page.getByRole("status")).toHaveText(resultsLabel(9));
  await expect(page.getByRole("link", { name: /Le Burger Cotonou/ })).toBeVisible();
  await expect(page.getByRole("link", { name: /Le Maquis des Copains/ })).toBeVisible();
  await expect(page.getByRole("link", { name: /Le Petit Baobab/ })).toBeVisible();

  // Combinaison sans résultat : aucune adresse japonaise à 1 / 4.
  await page.goto(
    `/fr/restaurants?price_range=1&cuisine_type=${encodeURIComponent("Japonaise")}`,
  );

  await expect(page.getByRole("status")).toHaveText("0 restaurant trouvé");
  await expect(page.getByText("Aucun restaurant trouvé")).toBeVisible();
  await expect(cards(page)).toHaveCount(0);
});

test("liste : filtre fraîcheur, total API et survie au changement de page", async ({
  page,
  request,
}) => {
  // Totaux et noms lus depuis l'API : indépendant de l'âge du seed.
  // Le web borne `per_page` à 24 (pagination.ts) ; l'API, elle, peut dépasser.
  const fresh = await apiList(request, "fresh=1&per_page=24");
  const freshTotal = fresh.meta.total;
  const all = await apiList(request, "per_page=100");
  const stale = all.data.find(
    (restaurant) =>
      restaurant.freshness_days === null || restaurant.freshness_days > 7,
  );
  expect(stale).toBeDefined();

  // 1) Filtre : page entière (24) pour prouver l'absence de tout non frais.
  await page.goto("/fr/restaurants?per_page=24");
  await page.getByRole("checkbox", { name: "Menus à jour" }).check();
  await page.getByRole("button", { name: "Filtrer" }).click();

  await expect(page).toHaveURL(/fresh=1/);
  await expect(
    page.getByRole("checkbox", { name: "Menus à jour" }),
  ).toBeChecked();
  await expect(page.getByRole("status")).toHaveText(resultsLabel(freshTotal));
  await expect(cards(page)).toHaveCount(fresh.data.length);

  for (const restaurant of fresh.data) {
    await expect(
      page.getByRole("link", { name: namePattern(restaurant.name) }),
    ).toBeVisible();
  }
  if (stale !== undefined) {
    await expect(
      page.getByRole("link", { name: namePattern(stale.name) }),
    ).toHaveCount(0);
  }

  // 2) Le filtre survit à la pagination (per_page=1 force les pages).
  test.skip(
    freshTotal < 2,
    "Seed avec moins de 2 menus frais : pagination fraîcheur impossible.",
  );

  await page.goto("/fr/restaurants?per_page=1&fresh=1");
  const next = page.getByRole("link", { name: "Suivant" });
  await expect(next).toHaveAttribute("href", /fresh=1/);
  await expect(next).toHaveAttribute("href", /per_page=1/);
  await expect(page.getByRole("status")).toHaveText(resultsLabel(freshTotal));

  await next.click();

  await expect(page).toHaveURL(/fresh=1/);
  await expect(page).toHaveURL(/page=2/);
  await expect(page.getByRole("status")).toHaveText(resultsLabel(freshTotal));
  await expect(page.getByRole("link", { name: "Précédent" })).toBeVisible();
});

test("liste : tri par nom (Attiéké Palace en premier)", async ({ page }) => {
  await page.goto("/fr/restaurants?sort=name");

  await expect(cards(page).first()).toContainText("Attiéké Palace");
});

test("liste : pagination per_page=5 page=2", async ({ page, request }) => {
  const all = await apiList(request, "per_page=24");
  const total = all.meta.total;
  const pages = Math.ceil(total / 5);

  await page.goto("/fr/restaurants?per_page=5&page=2");

  await expect(page.getByRole("status")).toHaveText(resultsLabel(total));
  await expect(cards(page)).toHaveCount(5);
  await expect(
    page.getByRole("navigation", { name: `Page 2 sur ${pages}` }),
  ).toBeVisible();

  const prev = page.getByRole("link", { name: "Précédent" });
  await expect(prev).toBeVisible();
  await expect(prev).toHaveAttribute("href", /per_page=5/);
  await expect(page.getByRole("link", { name: "Suivant" })).toHaveAttribute(
    "href",
    /per_page=5/,
  );

  // Borne basse : per_page=0 est ramené à 1 (l'API refuserait 0).
  await page.goto("/fr/restaurants?per_page=0");
  await expect(cards(page)).toHaveCount(1);
  await expect(
    page.getByRole("navigation", { name: `Page 1 sur ${total}` }),
  ).toBeVisible();

  // Borne haute : le formulaire réutilise la taille effective (24, pas 999).
  await page.goto("/fr/restaurants?per_page=999");
  await page.getByRole("button", { name: "Filtrer" }).click();
  await expect(page).toHaveURL(/per_page=24/);
});

/**
 * LCP de la liste : la première rangée desktop (grille lg:grid-cols-3,
 * cf. page.tsx `priority={index < 3}`) précharge sa photo, le reste reste
 * en chargement différé. La découverte tardive de la photo de la première
 * carte portait le LCP mobile au-delà de 3 s (#43).
 */
test("liste : la première rangée précharge ses photos (LCP)", async ({
  page,
}) => {
  await page.goto("/fr/restaurants");

  const images = page.locator('main a[href*="/restaurants/"] img');
  await expect(images.nth(0)).not.toHaveAttribute("loading", "lazy");
  await expect(images.nth(2)).not.toHaveAttribute("loading", "lazy");
  // 4e carte : hors première rangée, toujours différée.
  await expect(images.nth(3)).toHaveAttribute("loading", "lazy");
});

/**
 * La liste lit `searchParams` et l'API à chaque visite : aucune réponse,
 * HTML ou payload RSC, ne doit être stockable par un cache de route. Next 15
 * a changé ses défauts, le contrat de fraîcheur ne bouge pas (ADR-015).
 */
test("liste : réponse non stockable (HTML et RSC)", async ({ request }) => {
  await expectNotStorable(
    request,
    "/fr/restaurants?sort=name&per_page=5&page=2",
  );
});

/**
 * Une page hors de la borne API (#47) doit afficher la page d'erreur, jamais
 * la page 1 sous une URL géante.
 */
test("liste : page hors bornes affiche la page d'erreur", async ({ page }) => {
  // Next streame la coquille de la liste avant de résoudre le 404 : le statut
  // observé peut rester 200, mais le noindex et la page d'erreur font foi.
  await page.goto("/fr/restaurants?page=10001");

  await expect(
    page.getByRole("heading", {
      name: "Oups, cette page n'est pas à la carte.",
    }),
  ).toBeVisible();
  await expect(
    page.getByRole("link", { name: "Retour aux restaurants" }),
  ).toBeVisible();
  await expect(page.locator('meta[name="robots"]').first()).toHaveAttribute(
    "content",
    /noindex/,
  );
  await expect(cards(page)).toHaveCount(0);
});
