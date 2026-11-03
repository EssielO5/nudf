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
 * fichier. La durée vient de `config/magic_link.php` (ADR-010, 30 j figés) :
 * le lien expiré est produit par surcharge de config (MAGIC_LINK_DAYS), jamais
 * par une option de durée (A3, revue #36).
 */
const cachedLinks = new Map<string, string>();

/** Libellé accessible court (contexte Node, parcours clavier). */
function shortLabel(value: string | null, max = 60): string {
  return (value ?? "").trim().replace(/\s+/g, " ").slice(0, max);
}

function hasLabel(labels: string[], fragment: string): boolean {
  return labels.some((label) => label.includes(fragment));
}

/** Échec JSON générique après un court délai, pour observer l'état d'attente. */
async function fulfillJsonError(
  route: import("@playwright/test").Route,
): Promise<void> {
  await new Promise((resolve) => setTimeout(resolve, 400));
  await route.fulfill({
    status: 500,
    contentType: "application/json",
    body: JSON.stringify({
      error: { code: "HTTP_ERROR", message: "Erreur", details: [] },
    }),
  });
}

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

function buildMagicLink(expired: boolean): string {
  const key = expired ? "expired" : "default";
  const cached = cachedLinks.get(key);
  if (cached !== undefined) {
    return cached;
  }

  const args = ["compose", "exec", "-T"];
  if (expired) {
    args.push("-e", "MAGIC_LINK_DAYS=-1");
  }
  args.push("api", "php", "artisan", "restaurant:link", SLUG);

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

function magicLink(): string {
  return buildMagicLink(false);
}

/**
 * menu_updated_at du restaurant e2e, lu via tinker (même canal docker exec
 * que `restaurant:link`). Le seed est relatif (`now()->subDays(...)`), donc
 * sans valeur canonique : le scénario de confirmation capture sa valeur
 * d'entrée pour la restaurer, comme le toggle restaure l'état du plat.
 */
function readSeedMenuUpdatedAt(): string | null {
  const output = execFileSync(
    "docker",
    [
      "compose",
      "exec",
      "-T",
      "api",
      "php",
      "artisan",
      "tinker",
      "--execute",
      "echo json_encode(App\\Models\\Restaurant::where('slug', 'pasta-paradise')->value('menu_updated_at'));",
    ],
    { cwd: repoRoot(), encoding: "utf8" },
  ).trim();

  const decoded: unknown = JSON.parse(output);

  return typeof decoded === "string" ? decoded : null;
}

/** Restaure menu_updated_at après le scénario de confirmation (D5). */
function restoreSeedMenuUpdatedAt(initial: string | null): void {
  const value = initial === null ? "null" : `'${initial}'`;
  execFileSync(
    "docker",
    [
      "compose",
      "exec",
      "-T",
      "api",
      "php",
      "artisan",
      "tinker",
      "--execute",
      `App\\Models\\Restaurant::where('slug', 'pasta-paradise')->update(['menu_updated_at' => ${value}]);`,
    ],
    { cwd: repoRoot(), encoding: "utf8" },
  );
}

function expiredMagicLink(): string {
  return buildMagicLink(true);
}

test.beforeEach(() => {
  // Hygiène de quota : les fetches SSR et API de la suite partagent l'IP du
  // serveur Next sous throttle `api` (60 req/min, prouvé : 70 appels rafale =
  // 33×429). On repart de zéro avant chaque test pour que chacun mesure son
  // périmètre, pas le quota des précédents (#39). Le contrôle du 429
  // lui-même est verrouillé côté API (PHPUnit).
  execFileSync("docker", ["compose", "exec", "-T", "api", "php", "artisan", "cache:clear"], {
    cwd: repoRoot(),
    encoding: "utf8",
  });
});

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

  // Hygiène : la confirmation avance menu_updated_at à maintenant ; on
  // capture la valeur d'entrée pour la restaurer en fin de scénario.
  const initialMenuDate = readSeedMenuUpdatedAt();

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

  // Le seed n'est pas supposé muté : on restaure la date d'entrée.
  restoreSeedMenuUpdatedAt(initialMenuDate);
});

test("disponibilité : le toggle met à jour la fiche publique", async ({
  page,
}) => {
  await page.goto(magicLink());

  // L'écran charge ses données via la lecture signée : on attend le titre
  // avant de cibler le switch (full suite chargée, même durcissement, #39).
  await expect(
    page.getByRole("heading", { level: 1, name: NAME }),
  ).toBeVisible({ timeout: 30000 });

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
  await page.route("**/api/v1/r/verify/*/dishes/*", fulfillJsonError);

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
  // Lien réellement signé par `restaurant:link`, dont l'échéance est passée
  // (durée surchargée via MAGIC_LINK_DAYS, cf. A3).
  await page.goto(expiredMagicLink());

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
        // Contexte navigateur : shortLabel (Node) n'est pas appelable ici,
        // la forme courte est donc inlinée.
        const raw =
          element.getAttribute("aria-label") ?? element.textContent ?? "";
        return {
          label: raw.trim().replace(/\s+/g, " ").slice(0, 40),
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

test("clavier : confirmation et toggles atteignables avec focus visible", async ({
  page,
}) => {
  await page.goto(magicLink());

  await expect(
    page.getByRole("heading", { level: 1, name: NAME }),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Confirmer le menu" }),
  ).toBeVisible();

  // Contrôles attendus : confirmation, lien public et un toggle par plat.
  // Les noms des plats viennent du DOM, pas d'une liste en dur : ajouter un
  // plat au seed étend la couverture sans toucher au test.
  const switches = page.getByRole("switch");
  const switchCount = await switches.count();
  expect(switchCount).toBeGreaterThan(0);

  const dishNames: string[] = [];
  for (let i = 0; i < switchCount; i++) {
    const raw = await switches.nth(i).getAttribute("aria-label");
    const dish = shortLabel(raw).split(" : ")[0] ?? "";
    if (dish !== "") {
      dishNames.push(dish);
    }
  }
  expect(dishNames).toHaveLength(switchCount);

  const expected = ["Confirmer le menu", "Voir ma fiche publique", ...dishNames];

  // Parcours réel au clavier : chaque Tab déplace le focus, sans souris.
  const focused: string[] = [];
  const outlines = new Map<string, string>();

  for (let i = 0; i < 120; i++) {
    await page.keyboard.press("Tab");

    const state = await page.evaluate(() => {
      const element = document.activeElement;
      if (!(element instanceof HTMLElement)) {
        return null;
      }
      const style = getComputedStyle(element);

      return {
        label: (element.getAttribute("aria-label") ?? element.textContent ?? "")
          .trim()
          .replace(/\s+/g, " ")
          .slice(0, 60),
        outline: `${style.outlineStyle} ${style.outlineWidth}`,
      };
    });

    if (state === null || state.label === "") {
      continue;
    }
    focused.push(state.label);

    for (const fragment of expected) {
      if (!outlines.has(fragment) && state.label.includes(fragment)) {
        outlines.set(fragment, state.outline);
      }
    }

    if (expected.every((fragment) => hasLabel(focused, fragment))) {
      break;
    }
  }

  for (const fragment of expected) {
    expect(hasLabel(focused, fragment)).toBe(true);
    // Règle globale `:focus-visible` (globals.css) : contour 3 px.
    expect(outlines.get(fragment) ?? "").toContain("3px");
  }
});

test("chargement en échec : écran d'erreur avec bouton Réessayer", async ({
  page,
}) => {
  // Le lien est généré avant la coupure : `restaurant:link` exige l'API.
  // La récupération après redémarrage n'est pas rejouée ici : la coupure
  // conteneur laisse des connexions keep-alive mortes dans le pool du serveur
  // Next, artefact d'environnement sans rapport avec l'écran.
  const link = magicLink();
  const root = repoRoot();

  try {
    execFileSync("docker", ["compose", "stop", "api"], {
      cwd: root,
      encoding: "utf8",
    });

    await page.goto(link);

    await expect(
      page.getByRole("heading", {
        level: 1,
        name: "Impossible de charger votre espace",
      }),
    ).toBeVisible();
    await expect(
      page.getByText("Vérifiez votre connexion puis réessayez.", {
        exact: false,
      }),
    ).toBeVisible();
    await expect(
      page.getByRole("button", { name: "Réessayer" }),
    ).toBeVisible();
    // Aucune donnée du restaurant sur l'écran d'erreur.
    await expect(page.getByText(NAME)).toHaveCount(0);
  } finally {
    execFileSync("docker", ["compose", "start", "api"], {
      cwd: root,
      encoding: "utf8",
    });

    await expect
      .poll(
        async () => {
          try {
            const response = await fetch("http://localhost:8000/up");
            return response.status;
          } catch {
            return 0;
          }
        },
        { timeout: 60000 },
      )
      .toBe(200);
  }
});

test("confirmation en échec : message conservé, bouton restauré", async ({
  page,
}) => {
  // Seul le POST de confirmation échoue : la lecture reste réelle.
  await page.route("**/api/v1/r/verify/*", async (route) => {
    if (route.request().method() === "POST") {
      await fulfillJsonError(route);
    } else {
      await route.continue();
    }
  });

  await page.goto(magicLink());

  await page.getByRole("button", { name: "Confirmer le menu" }).click();

  await expect(
    page.getByRole("button", { name: "Confirmation en cours…" }),
  ).toBeDisabled();
  await expect(
    page.getByText("La confirmation a échoué. Réessayez.", { exact: true }),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: "Confirmer le menu" }),
  ).toBeEnabled();
  // Aucun succès inventé : le message de confirmation n'apparaît pas.
  await expect(page.getByText("Menu confirmé").first()).toHaveCount(0);
});

/**
 * Secret porteur (#42) : le lien magique ne doit jamais finir dans un cache
 * HTTP, ni en HTML ni en payload RSC (navigation interne). Les en-têtes de
 * `next.config.mjs` sont vérifiés sur la réponse réelle de Next 15.
 */
test("lien magique : no-store, no-referrer et noindex (HTML et RSC)", async ({
  request,
}) => {
  const link = magicLink();

  const html = await request.get(link);
  const rsc = await request.get(link, { headers: { RSC: "1" } });

  // En-têtes communs aux deux variantes ; les écarts suivent.
  for (const [kind, response] of [
    ["html", html],
    ["rsc", rsc],
  ] as const) {
    expect(response.status(), kind).toBe(200);
    expect(response.headers()["cache-control"], kind).toContain("no-store");
    expect(response.headers()["referrer-policy"], kind).toBe("no-referrer");
    expect(response.headers()["x-robots-tag"], kind).toContain("noindex");
  }

  expect(html.headers()["x-robots-tag"]).toContain("nofollow");
  expect(rsc.headers()["content-type"]).toContain("text/x-component");

  const htmlBody = await html.text();
  expect(htmlBody).toMatch(
    /name="robots" content="[^"]*noindex[^"]*nofollow[^"]*nocache/,
  );
  expect(htmlBody).toContain('name="referrer" content="no-referrer"');
});

/**
 * La règle Vitest couvre la configuration ; ce test couvre l'artefact
 * réellement servi. `public/sw.js` est gitignoré et régénéré par le build :
 * la règle NetworkOnly sur /fr/r/ et /en/r/ doit y survivre et passer avant
 * les routes Workbox par défaut (ADR-015).
 */
test("PWA : le service worker régénéré garde le lien magique hors cache", async ({
  request,
}) => {
  const response = await request.get("/sw.js");

  expect(response.ok()).toBeTruthy();
  const sw = await response.text();
  expect(sw).toMatch(/\(\?:fr\|en\)\\\/r\\\/[^\n]{0,80}\.NetworkOnly/);

  // Les règles personnalisées sont préfixées : sans cet ordre, la route
  // `pages-rsc` ou `pages` capterait le lien avant NetworkOnly.
  const marker = "(?:fr|en)\\/r\\/";
  expect(sw.indexOf(marker)).toBeLessThan(sw.indexOf('"pages-rsc"'));
  expect(sw.indexOf(marker)).toBeLessThan(sw.indexOf('"pages"'));
});
