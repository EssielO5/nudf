import { execFileSync } from "node:child_process";
import { existsSync } from "node:fs";
import path from "node:path";
import { expect, test } from "@playwright/test";

/**
 * Lot écran restaurateur (#34) : parcours réel depuis le vrai lien signé produit
 * par `restaurant:link`. Le lien n'est jamais fabriqué par le test : il sort du
 * mécanisme existant (ADR-010, ticket #33).
 *
 * Prérequis : API et Postgres dans Docker (`docker compose up -d`), web sur
 * :3000 (`next start`). Le restaurant Pasta Paradise n'est utilisé par aucun
 * autre scénario E2E : le vérifier ou basculer un plat ne fausse ni le compteur
 * de l'accueil ni la sonde de vues de la fiche.
 */
const SLUG = "pasta-paradise";
const NAME = "Pasta Paradise";

/**
 * Un lien par échéance demandée : une seule génération de chacun pour tout le
 * fichier. `-1` jour produit un vrai lien signé déjà expiré.
 */
const cachedLinks = new Map<string, string>();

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

function magicLink(days?: number): string {
  const key = days === undefined ? "default" : String(days);
  const cached = cachedLinks.get(key);
  if (cached !== undefined) {
    return cached;
  }

  const args = [
    "compose",
    "exec",
    "-T",
    "api",
    "php",
    "artisan",
    "restaurant:link",
    SLUG,
  ];
  if (days !== undefined) {
    args.push(`--days=${days}`);
  }

  const output = execFileSync("docker", args, {
    cwd: repoRoot(),
    encoding: "utf8",
  }).trim();

  if (!output.startsWith("http")) {
    throw new Error(
      `restaurant:link n'a pas produit d'URL exploitable : ${output}`,
    );
  }

  cachedLinks.set(key, output);

  return output;
}

test("écran restaurateur : le lien signé ouvre le restaurant, les stats et le menu", async ({
  page,
}) => {
  await page.goto(magicLink());

  await expect(
    page.getByRole("heading", { level: 1, name: NAME }),
  ).toBeVisible();

  // Les deux libellés exacts demandés par le ticket (#34).
  await expect(page.getByText("Vues de la fiche", { exact: true })).toBeVisible();
  await expect(
    page.getByText("Clics vers le contact", { exact: true }),
  ).toBeVisible();
  await expect(page.getByTestId("stat-views")).toContainText(/\d/);
  await expect(page.getByTestId("stat-clicks")).toContainText(/\d/);

  // La fraîcheur est datée : date réelle ou absence assumée.
  await expect(page.getByTestId("verification-date")).toContainText(
    /Dernière vérification|Aucune vérification/,
  );

  // Catégories et plats réels du menu, pas une maquette.
  await expect(
    page.getByRole("heading", { level: 3, name: "Entrées" }),
  ).toBeVisible();
  await expect(
    page.getByRole("heading", { level: 3, name: "Plats" }),
  ).toBeVisible();
  await expect(
    page.getByRole("heading", { level: 3, name: "Desserts" }),
  ).toBeVisible();
  await expect(page.getByText("Lasagnes maison", { exact: true })).toBeVisible();

  await expect(
    page.getByRole("button", { name: "Confirmer le menu" }),
  ).toBeVisible();

  // Le lien discret mène à la fiche Visiteur.
  await expect(
    page.getByRole("link", { name: "Voir ma fiche publique" }),
  ).toHaveAttribute("href", `/fr/restaurants/${SLUG}`);
});

test("confirmation : « Vérifié aujourd'hui » apparaît aussi sur la fiche publique", async ({
  page,
}) => {
  await page.goto(magicLink());

  await page.getByRole("button", { name: "Confirmer le menu" }).click();

  // La fraîcheur affichée change réellement, pas seulement le message de succès.
  await expect(page.getByTestId("freshness-label")).toHaveText(
    "Vérifié aujourd'hui",
  );
  await expect(page.getByTestId("verification-date")).toContainText(
    "Dernière vérification",
  );

  // La fiche publique reflète la nouvelle fraîcheur (US 9).
  await page.goto(`/fr/restaurants/${SLUG}`);
  await expect(page.getByText("Vérifié aujourd'hui").first()).toBeVisible();
});

test("disponibilité : le toggle met à jour la fiche publique", async ({
  page,
}) => {
  await page.goto(magicLink());

  const toggle = page.getByRole("switch", { name: /Lasagnes maison/ });
  const initial = (await toggle.getAttribute("aria-checked")) === "true";

  await toggle.click();
  await expect(toggle).toHaveAttribute("aria-checked", String(!initial));
  await expect(toggle).toContainText(initial ? "Indisponible" : "Disponible");

  // La fiche publique reflète la disponibilité (US 26).
  await page.goto(`/fr/restaurants/${SLUG}`);
  const row = page
    .getByRole("listitem")
    .filter({ hasText: "Lasagnes maison" })
    .first();

  if (initial) {
    await expect(row).toContainText("Indisponible");
  } else {
    await expect(row).not.toContainText("Indisponible");
  }

  // La lecture suivante reflète l'écriture, puis on remet le plat dans son état
  // initial, quel qu'il soit : le seed n'est pas supposé disponible.
  await page.goto(magicLink());
  const restore = page.getByRole("switch", { name: /Lasagnes maison/ });
  await expect(restore).toHaveAttribute("aria-checked", String(!initial));

  await restore.click();
  await expect(restore).toHaveAttribute("aria-checked", String(initial));
});

test("toggle en échec : état d'attente puis retour à l'état précédent", async ({
  page,
}) => {
  // L'API réelle reste seule juge de la signature : seul le PATCH est ralenti
  // puis mis en échec pour observer l'état d'attente et le retour arrière.
  await page.route("**/api/v1/r/verify/*/dishes/*", async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 400));
    await route.fulfill({
      status: 500,
      contentType: "application/json",
      body: JSON.stringify({
        error: { code: "HTTP_ERROR", message: "Erreur", details: [] },
      }),
    });
  });

  await page.goto(magicLink());

  const toggle = page.getByRole("switch", { name: /Bruschetta al pomodoro/ });
  const initial = await toggle.getAttribute("aria-checked");

  await toggle.click();

  await expect(toggle).toBeDisabled();
  await expect(toggle).toContainText("Mise à jour…");
  await expect(page.getByTestId("toggle-error")).toContainText(
    "état précédent",
  );
  await expect(toggle).toBeEnabled();
  await expect(toggle).toHaveAttribute("aria-checked", initial ?? "");
});

test("lien expiré : état d'erreur sans donnée du restaurant", async ({
  page,
}) => {
  // Lien réellement signé par `restaurant:link`, dont l'échéance est passée.
  await page.goto(magicLink(-1));

  await expect(
    page.getByRole("heading", { level: 1, name: "Lien expiré ou invalide" }),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Confirmer le menu" }),
  ).toHaveCount(0);
  await expect(page.getByText(NAME)).toHaveCount(0);
});

test("lien invalide : état d'erreur sans donnée du restaurant", async ({
  page,
}) => {
  const url = new URL(magicLink());
  url.searchParams.set("signature", "0".repeat(64));

  await page.goto(url.toString());

  await expect(
    page.getByRole("heading", { level: 1, name: "Lien expiré ou invalide" }),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Confirmer le menu" }),
  ).toHaveCount(0);
  await expect(page.getByText(NAME)).toHaveCount(0);
});

test("mobile 360 : aucun débordement horizontal et cibles de 44 px", async ({
  page,
}) => {
  await page.setViewportSize({ width: 360, height: 800 });
  await page.goto(magicLink());

  await expect(
    page.getByRole("heading", { level: 1, name: NAME }),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Confirmer le menu" }),
  ).toBeVisible();

  const width = await page.evaluate(() => ({
    client: document.documentElement.clientWidth,
    scroll: document.documentElement.scrollWidth,
    body: document.body.scrollWidth,
  }));
  expect(width.scroll).toBeLessThanOrEqual(width.client);
  expect(width.body).toBeLessThanOrEqual(width.client);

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
