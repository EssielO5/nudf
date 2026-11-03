import { execFileSync } from "node:child_process";
import { existsSync } from "node:fs";
import path from "node:path";
import { expect, test } from "@playwright/test";

/**
 * Garde-fou visuel (incident lot UI : globals.css jamais importé).
 * Le CSS Tailwind DOIT être chargé, sinon les pages rendent en HTML nu.
 */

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

test("le CSS est chargé (pas de HTML nu)", async ({ page }) => {
  await page.goto("/fr");

  const stylesheets = page.locator('link[rel="stylesheet"]');
  await expect(stylesheets.first()).toBeAttached();

  const mainDisplay = await page
    .locator("main")
    .first()
    .evaluate((element) => getComputedStyle(element).display);
  expect(mainDisplay).toBe("flex");
});

/**
 * Structure visuelle (lot UI) : header/nav, footer, visuels placeholder,
 * notes réalistes - fini le HTML nu et les pages vides.
 */
test("structure visuelle : header, footer, visuels, notes", async ({
  page,
}) => {
  await page.goto("/fr/restaurants?per_page=12");

  await expect(page.getByRole("banner")).toBeVisible();
  await expect(
    page.getByRole("navigation", { name: "Navigation principale" }),
  ).toBeVisible();
  await expect(page.getByRole("contentinfo")).toBeVisible();
  await expect(page.getByTestId("restaurant-visual").first()).toBeVisible();

  const card = page.getByRole("link", { name: /Le Palais Béninois/ });
  await expect(card.getByText("4,2")).toBeVisible();
  await expect(card.getByTestId("freshness-meter")).toBeVisible();
});

/**
 * Direction MAQUIS (choix du propriétaire, 2026-10-31) : le hero parle de
 * Cotonou, la carte vedette est un vrai objet de page, et les cartes montrent
 * une photo - pas un dégradé générique.
 */
test("direction Maquis : hero, carte vedette, photos", async ({ page }) => {
  await page.goto("/fr");

  await expect(
    page.getByRole("heading", { name: "Cotonou a bon goût." }),
  ).toBeVisible();
  const featured = page.getByTestId("featured-card");
  await expect(featured).toBeVisible();
  await expect(
    featured.getByTestId("restaurant-visual").locator("img"),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Autour de moi" }),
  ).toBeVisible();

  await page.goto("/fr/restaurants?per_page=12");
  const card = page.getByRole("link", { name: /Le Palais Béninois/ });
  await expect(card.getByTestId("restaurant-visual").locator("img")).toBeVisible();
});

/**
 * Parcours visiteur Phase 1 : accueil → géoloc → liste triée → fiche → menu.
 * Prérequis : API (seed 12 restos) + `next start` sur :3000.
 */
test("parcours complet : accueil → géoloc → liste → fiche → menu", async ({
  page,
}) => {
  await page.goto("/fr");
  await page.getByRole("button", { name: "Autour de moi" }).click();

  await expect(page).toHaveURL(/\/fr\/restaurants\?lat=.*&lng=.*/);
  await expect(page.getByText("10 restaurants trouvés")).toBeVisible();

  await page.getByRole("link", { name: /Le Palais Béninois/ }).click();
  await expect(page).toHaveURL(
    /\/fr\/restaurants\/le-palais-beninois/,
  );

  await expect(
    page.getByRole("heading", { name: "Menu" }),
  ).toBeVisible();
  await expect(page.getByText("Pâte + sauce arachide")).toBeVisible();
  await expect(page.getByText(/FCFA/).first()).toBeVisible();
  await expect(page.getByText(/Vérifié il y a \d+ jour/)).toBeVisible();
  await expect(page.getByText("+22921300000")).toBeVisible();

  // Le lien existe dans le HTML avant que React ait hydraté la page : un
  // clic trop tôt ne déclenche pas le tracking (constaté en local lent,
  // #39). On attend la fin du chargement réseau, l'hydratation suit.
  await page.waitForLoadState("networkidle");

  const [clickRequest] = await Promise.all([
    page.waitForRequest(
      (request) =>
        request.url().includes("/click") && request.method() === "POST",
    ),
    page.getByRole("link", { name: "+22921300000" }).click(),
  ]);
  expect(clickRequest.postDataJSON()).toEqual({ target: "phone" });
  const clickResponse = await clickRequest.response();
  expect(clickResponse?.status()).toBe(200);
});

test("fallback ville sans géolocalisation", async ({ page }) => {
  await page.goto("/fr");
  await page.getByPlaceholder("Ex. Cotonou").fill("Ouidah");
  await page.getByRole("button", { name: "Chercher" }).click();

  await expect(page).toHaveURL(/city=Ouidah/);
  await expect(page.getByText("Chez Maman Bénin")).toBeVisible();
});

/**
 * Traductions anglaises (ticket #37) : l'accueil, la liste et une fiche
 * rendent des libellés, jamais de clé brute next-intl.
 */
test("anglais : accueil, liste et fiche sans clé brute", async ({ page }) => {
  await page.goto("/en");
  await expect(
    page.getByRole("heading", { name: /Cotonou has good taste/ }),
  ).toBeVisible();
  await expect(
    page.getByRole("navigation", { name: "Main navigation" }),
  ).toBeVisible();
  await expect(page.getByRole("button", { name: "Near me" })).toBeVisible();

  for (const url of [
    "/en",
    "/en/restaurants?per_page=12",
    "/en/restaurants/le-palais-beninois",
  ]) {
    await page.goto(url);
    const body = await page.locator("body").innerText();
    expect(body).not.toMatch(
      /\b(Nav|Footer|Home|Restaurants|Restaurateur|Error|NotFound)\.[a-z0-9_]+/,
    );
  }

  // La fiche est la troisième page d'affilée : en suite chargée, sa réponse
  // peut dépasser les 5 s par défaut (même durcissement que le parcours, #39).
  await expect(page.getByRole("heading", { name: "Menu" })).toBeVisible({
    timeout: 30000,
  });
});
