import { execFileSync } from "node:child_process";
import { existsSync } from "node:fs";
import path from "node:path";
import { expect, test } from "@playwright/test";
import type { Page, Request } from "@playwright/test";

/**
 * Ticket perf navigation (2026-11-05) : un clic interne doit rester une
 * navigation client. Symptôme mesuré : clic CTA 4252 ms, document rechargé,
 * 8,85 Mo de JavaScript réexécutés.
 *
 * Le marqueur `window.__navMarker` posé avant le clic est la preuve directe :
 * il survit à une navigation client, il disparaît à un rechargement complet.
 * Prérequis : API sur :8000 et `next start` sur :3000 (build de production).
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
  // serveur Next sous throttle `api` (60 req/min). On repart de zéro pour que
  // la mesure porte sur la navigation, pas sur un 429 hérité (même purge que
  // la liste et le parcours).
  execFileSync(
    "docker",
    ["compose", "exec", "-T", "api", "php", "artisan", "cache:clear"],
    {
      cwd: repoRoot(),
      encoding: "utf8",
    },
  );
});

/**
 * Préchauffe une route avant la mesure. Le premier appel API à froid coûte
 * 1,4 à 1,9 s (mesure du 2026-11-04, hors périmètre de ce ticket) : la mesure
 * « à chaud » ne doit pas le compter, sinon le budget dépend du démarrage du
 * serveur et non de la navigation.
 */
async function warmRoute(page: Page, route: string): Promise<void> {
  const response = await page.request.get(route);
  expect(response.ok(), `préchauffage de ${route}`).toBeTruthy();
}

interface NavMetrics {
  clickToVisibleMs: number;
  fullDocumentReload: boolean;
  markerSurvived: boolean;
  scriptBytesDecoded: number;
  scriptFiles: number;
}

/**
 * Mesure une navigation déclenchée par un clic.
 *
 * - `fullDocumentReload` : une requête `document` est partie pendant le clic.
 * - `scriptBytesDecoded` : octets JavaScript décodés chargés pendant le clic
 *   (`decodedBodySize` des entrées Performance). En navigation client, seuls
 *   les nouveaux chunks comptent ; en rechargement, tout le document est
 *   rejoué, donc tous les scripts du nouveau document sont comptés.
 */
async function measureClickNavigation(
  page: Page,
  click: () => Promise<void>,
  visible: () => Promise<void>,
): Promise<NavMetrics> {
  const marker = `nav-${Date.now()}-${Math.random().toString(36).slice(2)}`;
  const navStart = await page.evaluate((value) => {
    (window as unknown as { __navMarker?: string }).__navMarker = value;
    return performance.now();
  }, marker);

  let documentRequests = 0;
  const onRequest = (request: Request): void => {
    if (request.resourceType() === "document") {
      documentRequests += 1;
    }
  };
  page.on("request", onRequest);

  const startedAt = Date.now();
  try {
    await click();
    await visible();
  } finally {
    page.off("request", onRequest);
  }
  const clickToVisibleMs = Date.now() - startedAt;
  const fullDocumentReload = documentRequests > 0;

  const observed = await page.evaluate(
    ({ since, reloaded }) => {
      const currentMarker = (window as unknown as { __navMarker?: string })
        .__navMarker;
      const entries = performance.getEntriesByType(
        "resource",
      ) as PerformanceResourceTiming[];
      const scripts = entries.filter(
        (entry) =>
          entry.initiatorType === "script" || /\.js(\?|$)/.test(entry.name),
      );
      const counted = reloaded
        ? scripts
        : scripts.filter((entry) => entry.startTime >= since);
      return {
        marker: currentMarker ?? null,
        bytes: counted.reduce((sum, entry) => sum + entry.decodedBodySize, 0),
        files: counted.length,
      };
    },
    { since: navStart, reloaded: fullDocumentReload },
  );

  return {
    clickToVisibleMs,
    fullDocumentReload,
    markerSurvived: observed.marker === marker,
    scriptBytesDecoded: observed.bytes,
    scriptFiles: observed.files,
  };
}

function report(label: string, metrics: NavMetrics): void {
  console.log(
    `[navigation] ${label} : ${metrics.clickToVisibleMs} ms, ` +
      `rechargement document = ${metrics.fullDocumentReload}, ` +
      `marqueur conservé = ${metrics.markerSurvived}, ` +
      `JavaScript ${metrics.scriptBytesDecoded} octets décodés ` +
      `(${metrics.scriptFiles} fichiers)`,
  );
  test.info().annotations.push({
    type: "mesure",
    description: `${label} ${JSON.stringify(metrics)}`,
  });
}

/** Le budget de 1500 ms ne s'applique qu'au build de production. */
function assertBudget(metrics: NavMetrics): void {
  if (process.env.PERF_BUDGET === "1") {
    expect(
      metrics.clickToVisibleMs,
      "clic vers page visible sous 1500 ms (build de production)",
    ).toBeLessThan(1500);
  }
}

test("navigation : le CTA Trouver un resto reste en navigation client", async ({
  page,
}) => {
  await warmRoute(page, "/fr/restaurants");
  await page.goto("/fr");
  // Laisse l'hydratation et le prefetch se terminer : la mesure porte sur le
  // clic, pas sur un chargement initial encore en cours.
  await page.waitForLoadState("networkidle");

  const cta = page
    .getByRole("navigation", { name: "Navigation principale" })
    .getByRole("link", { name: "Trouver un resto" });

  const metrics = await measureClickNavigation(
    page,
    () => cta.click(),
    async () => {
      await expect(page.locator("main#tables")).toBeVisible();
      await expect(page).toHaveURL(/\/fr\/restaurants$/);
    },
  );
  report("CTA /fr -> /fr/restaurants", metrics);

  expect(
    metrics.markerSurvived,
    "le marqueur window doit survivre : navigation client, pas rechargement",
  ).toBe(true);
  expect(
    metrics.fullDocumentReload,
    "aucune requête document ne doit partir pendant le clic",
  ).toBe(false);
  assertBudget(metrics);
});

test("navigation : la première carte ouvre la fiche en navigation client", async ({
  page,
}) => {
  // Tri par nom : la première carte est « Chez Maman Bénin ». Le premier
  // restaurant de l'ordre par défaut (`sushis-zen`) sert de sonde de
  // `views_count` à `restaurant-detail.spec.ts` ; le visiter ici fausserait
  // son delta quand la suite tourne en parallèle.
  await warmRoute(page, "/fr/restaurants?sort=name");
  await page.goto("/fr/restaurants?sort=name");
  await page.waitForLoadState("networkidle");

  const firstCard = page.locator('main a[href*="/restaurants/"]').first();
  const firstCardHref = await firstCard.getAttribute("href");
  expect(firstCardHref, "la première carte doit porter un href").not.toBeNull();
  await warmRoute(page, firstCardHref ?? "/fr/restaurants");

  const metrics = await measureClickNavigation(
    page,
    () => firstCard.click(),
    async () => {
      await expect(page).toHaveURL(/\/fr\/restaurants\/[^/]+$/);
      await expect(page.locator("header h1")).toBeVisible();
    },
  );
  report("carte liste -> fiche", metrics);

  expect(
    metrics.markerSurvived,
    "le marqueur window doit survivre : navigation client, pas rechargement",
  ).toBe(true);
  expect(
    metrics.fullDocumentReload,
    "aucune requête document ne doit partir pendant le clic",
  ).toBe(false);
  assertBudget(metrics);
});
