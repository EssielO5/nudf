import { execFileSync } from "node:child_process";
import { existsSync } from "node:fs";
import path from "node:path";
import { expect, test } from "@playwright/test";
import type { APIRequestContext } from "@playwright/test";
import { expectNotStorable } from "./cache-contract";

/**
 * Lot réparations MVP (T3) : la fiche propage le 404 de l'API et une visite
 * n'incrémente `views_count` qu'une fois.
 * Seam le plus haut : navigateur réel + API réelle (seed 12 restaurants).
 * Prérequis : API sur :8000 et `next start` sur :3000.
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

interface ApiRestaurant {
  slug: string;
  views_count: number;
}

interface ApiListResponse {
  data: ApiRestaurant[];
}

/**
 * `views_count` lu depuis la liste : `GET /restaurants/:slug` incrémente le
 * compteur, il ne peut donc pas servir de sonde (contrat API inchangé).
 */
async function viewsCount(
  request: APIRequestContext,
  slug: string,
): Promise<number> {
  const response = await request.get(
    `${API_URL}/api/v1/restaurants?per_page=24`,
  );
  expect(response.ok()).toBeTruthy();
  const body = (await response.json()) as ApiListResponse;
  const restaurant = body.data.find((item) => item.slug === slug);
  if (restaurant === undefined) {
    throw new Error(`restaurant ${slug} absent du seed`);
  }
  return restaurant.views_count;
}

/** Fiche valide : le seed et le parcours de `journey.spec.ts`. */
const VALID_SLUG = "le-palais-beninois";

/**
 * Sonde de `views_count` : un restaurant que les autres fichiers e2e ne
 * visitent pas. Ce fichier exécute ses scénarios en série, donc les siens ne
 * faussent pas le delta ; les workers parallèles des autres fichiers, si.
 */
const VIEW_SLUG = "sushis-zen";

test("fiche inexistante : HTTP 404 et page introuvable", async ({ page }) => {
  const response = await page.goto(
    "/fr/restaurants/ce-restaurant-nexiste-pas",
  );

  expect(response?.status()).toBe(404);

  await expect(
    page.getByRole("heading", { name: "Page introuvable" }),
  ).toBeVisible();
  await expect(
    page.getByRole("link", { name: "Retour à l'accueil" }),
  ).toBeVisible();

  // Une page introuvable, pas une fiche vide.
  await expect(page.getByRole("heading", { name: "Menu" })).toHaveCount(0);
  await expect(page.getByRole("heading", { level: 1 })).toHaveText(
    "Page introuvable",
  );
});

test("fiche valide : HTTP 200 et menu affiché", async ({ page }) => {
  const response = await page.goto(`/fr/restaurants/${VALID_SLUG}`);

  expect(response?.status()).toBe(200);

  await expect(page.getByRole("heading", { name: "Menu" })).toBeVisible();
  await expect(page.getByText("Pâte + sauce arachide")).toBeVisible();
  await expect(
    page.getByRole("heading", { name: "Le Palais Béninois" }),
  ).toBeVisible();
});

test("visite de fiche : une seule vue comptée", async ({
  page,
  request,
}) => {
  const before = await viewsCount(request, VIEW_SLUG);

  const response = await page.goto(`/fr/restaurants/${VIEW_SLUG}`);
  expect(response?.status()).toBe(200);
  await expect(page.getByRole("heading", { name: "Menu" })).toBeVisible();

  const after = await viewsCount(request, VIEW_SLUG);
  expect(after - before).toBe(1);
});

/**
 * Parcours réel de la liste vers la fiche (la carte est une ancre, pas un
 * `<Link>` Next) : une visite compte une vue. Les défauts de cache et de
 * préchargement ont changé avec Next 15 ; le contrat ADR-013, non.
 */
test("liste vers fiche : une seule vue comptée", async ({ page, request }) => {
  const before = await viewsCount(request, VIEW_SLUG);

  await page.goto("/fr/restaurants?per_page=24");
  await page.locator(`main a[href$="/restaurants/${VIEW_SLUG}"]`).click();

  await expect(page).toHaveURL(new RegExp(`/fr/restaurants/${VIEW_SLUG}$`));
  await expect(page.getByRole("heading", { name: "Menu" })).toBeVisible();

  const after = await viewsCount(request, VIEW_SLUG);
  expect(after - before).toBe(1);
});

/**
 * Le préchargement RSC ne rend pas la fiche : il ne doit compter aucune vue
 * (ADR-013). Ce scénario verrouille le défaut Next 15 même si aucune carte
 * n'utilise encore `next/link`.
 */
test("préchargement RSC : aucune vue comptée", async ({ request }) => {
  const before = await viewsCount(request, VIEW_SLUG);

  const response = await request.get(`/fr/restaurants/${VIEW_SLUG}`, {
    headers: { RSC: "1", "Next-Router-Prefetch": "1" },
  });
  expect(response.status()).toBe(200);
  expect(response.headers()["content-type"]).toContain("text/x-component");

  const after = await viewsCount(request, VIEW_SLUG);
  expect(after - before).toBe(0);
});

/**
 * Le rendu dynamique reste la garantie du compteur et de la fraîcheur :
 * aucune réponse de fiche, HTML ou payload RSC, ne doit être stockable par un
 * cache de route (Next 15 a changé ses défauts ; le contrat ne bouge pas).
 */
test("fiche valide : réponse non stockable (HTML et RSC)", async ({
  request,
}) => {
  await expectNotStorable(request, `/fr/restaurants/${VALID_SLUG}`);
});
