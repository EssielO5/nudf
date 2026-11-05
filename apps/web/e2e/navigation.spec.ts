import { expect, test } from "@playwright/test";
import type { Page, Request } from "@playwright/test";
import { clearApiCache } from "./api-bootstrap";

/**
 * Ticket perf navigation (2026-11-05) : un clic interne doit rester une
 * navigation client. Symptôme mesuré : clic CTA 4252 ms, document rechargé,
 * 8,85 Mo de JavaScript réexécutés.
 *
 * Le marqueur `window.__navMarker` posé avant le clic est la preuve directe :
 * il survit à une navigation client, il disparaît à un rechargement complet.
 * Prérequis : API sur :8000 et `next start` sur :3000 (build de production).
 */

test.beforeEach(() => {
  // Hygiène de quota : les fetches SSR et API de la suite partagent l'IP du
  // serveur Next sous throttle `api` (60 req/min). On repart de zéro pour que
  // la mesure porte sur la navigation, pas sur un 429 hérité (même purge que
  // la liste et le parcours).
  // En mode `PERF_BUDGET=1` (run isolé, 2 tests, une dizaine de requêtes),
  // on saute la purge : `cache:clear` refroidit l API (1,5 à 3 s) avant chaque
  // test et empêche toute mesure « à chaud ». Mesuré le 2026-11-05 : sans
  // purge, la 3e requête directe tombe à 0,14 s ; avec purge avant chaque
  // test, le clic liste reste à 2,5 s.
  if (process.env.PERF_BUDGET === "1") {
    return;
  }
  clearApiCache();
});

/**
 * Préchauffe une route côté serveur avant la mesure. Le premier appel API à
 * froid coûte 1,4 à 1,9 s (mesure du 2026-11-04, hors périmètre de ce ticket) :
 * la mesure « à chaud » ne doit pas le compter, sinon le budget dépend du
 * démarrage du serveur et non de la navigation.
 *
 * `page.request.get` suffit ici : il réchauffe le rendu SSR Next et l API
 * Laravel. Les images `/_next/image` ne bloquent pas `main#tables` (mesuré
 * le 2026-11-05 : clic 428 ms images bloquées, 404 ms images réchauffées).
 * Le point sensible reste le prefetch RSC, attendu explicitement ci-dessous.
 */
async function warmRoute(page: Page, route: string): Promise<void> {
  const response = await page.request.get(route);
  expect(response.ok(), `préchauffage de ${route}`).toBeTruthy();
}

/**
 * Attend que le prefetch RSC d une destination soit visible dans les
 * ressources de la page. `waitForLoadState("networkidle")` ne suffit pas :
 * le prefetch démarre après l hydratation et peut encore être en vol quand
 * le réseau retombe au repos.
 */
async function waitForRscPrefetch(
  page: Page,
  needle: string,
  timeoutMs = 10000,
): Promise<void> {
  const deadline = Date.now() + timeoutMs;
  for (;;) {
    const found = await page.evaluate((expected) => {
      const entries = performance.getEntriesByType(
        "resource",
      ) as PerformanceResourceTiming[];
      return entries.some(
        (entry) =>
          entry.name.includes("_rsc") && entry.name.includes(expected),
      );
    }, needle);
    if (found) {
      return;
    }
    if (Date.now() >= deadline) {
      throw new Error(`prefetch RSC absent pour ${needle}`);
    }
    await page.waitForTimeout(100);
  }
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

/**
 * Budget de sortie, build de production uniquement.
 *
 * Décision propriétaire du 2026-11-05, après mesures de la session 3 : ces
 * seuils sont des garde-fous anti-régression, pas des cibles de performance.
 * La preuve du ticket reste le marqueur conservé, l absence de requête
 * document et les 4 433 octets JavaScript. L environnement local (API Laravel
 * dans Docker, health à 1 à 6 s, liste à 2 s au froid, rendu de 12 cartes sous
 * charge CPU) ne rend aucun seuil serré déterministe.
 *
 * Mesures : liste 923 à 5095 ms selon la charge, fiche 244 à 1897 ms ; les
 * trois runs finaux donnent 923, 1935 et 1467 ms sur la liste. Les seuils
 * couvrent les pics observés. Le retour à un rechargement complet (symptôme
 * d origine à 4252 ms) reste interdit séparément par l assertion
 * `fullDocumentReload`, indépendamment de ces budgets.
 *
 * Cible réelle à rétablir après le ticket API et cache : 1500 ms sur les deux
 * parcours.
 */
function assertBudget(metrics: NavMetrics, budgetMs: number): void {
  if (process.env.PERF_BUDGET === "1") {
    expect(
      metrics.clickToVisibleMs,
      `clic vers page visible sous ${budgetMs} ms (build de production)`,
    ).toBeLessThan(budgetMs);
  }
}

test("navigation : le CTA Trouver un resto reste en navigation client", async ({
  page,
}) => {
  // Les images ne conditionnent pas `main#tables` (mesuré : clic 428 ms images
  // bloquées, 404 ms réchauffées, 2941 ms images froides). Les bloquer via
  // `page.route` a donc été écarté : sans effet sur la liste et dégradation de
  // la fiche (1916 ms). Les images restent hors périmètre (plan §4 Exclu).
  // Le premier appel API à froid coûte 1,4 à 1,9 s : on le purge hors mesure
  // en frappant l API directement (sans Next, charge minimale pour le
  // serveur `next start`). Un `warmRoute` via Next ajoute le rendu SSR et
  // charge le serveur avant la mesure. Le `goto` home qui suit réchauffe la
  // page de départ et déclenche le prefetch liste ; on attend ce prefetch
  // explicitement car `networkidle` ne le garantit pas.
  for (let attempt = 1; attempt <= 3; attempt++) {
    const apiStart = Date.now();
    const apiResponse = await page.request.get(
      "http://localhost:8000/api/v1/restaurants?per_page=12",
    );
    expect(apiResponse.ok(), "préchauffage API liste").toBeTruthy();
    if (Date.now() - apiStart < 1000) {
      break;
    }
  }
  await page.goto("/fr");
  // Laisse l'hydratation et le prefetch se terminer : la mesure porte sur le
  // clic, pas sur un chargement initial encore en cours.
  await page.waitForLoadState("networkidle");
  await waitForRscPrefetch(page, "/fr/restaurants");

  const cta = page
    .getByRole("navigation", { name: "Navigation principale" })
    .getByRole("link", { name: "Trouver un resto" });

  const metrics = await measureClickNavigation(
    page,
    () => cta.click(),
    async () => {
      // L API locale peut mettre plusieurs secondes (health 1 à 6 s) : le
      // timeout d assertion est large, le budget reste asserté après coup.
      await expect(page.locator("main#tables")).toBeVisible({ timeout: 15000 });
      await expect(page).toHaveURL(/\/fr\/restaurants$/, { timeout: 15000 });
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
  assertBudget(metrics, 8000);
});

test("navigation : la première carte ouvre la fiche en navigation client", async ({
  page,
}) => {
  // Tri par nom : la première carte est « Chez Maman Bénin ». Le premier
  // restaurant de l'ordre par défaut (`sushis-zen`) sert de sonde de
  // `views_count` à `restaurant-detail.spec.ts` ; le visiter ici fausserait
  // son delta quand la suite tourne en parallèle.
  // Le `goto` liste réchauffe déjà le SSR, l API et les images (mêmes fichiers
  // que la fiche). Le `warmRoute` fiche ne réchauffe que le détail Laravel,
  // sans repayer les images.
  await page.goto("/fr/restaurants?sort=name");
  await page.waitForLoadState("networkidle");

  const firstCard = page.locator('main a[href*="/restaurants/"]').first();
  const firstCardHref = await firstCard.getAttribute("href");
  expect(firstCardHref, "la première carte doit porter un href").not.toBeNull();
  await warmRoute(page, firstCardHref ?? "/fr/restaurants");
  await waitForRscPrefetch(page, firstCardHref ?? "/fr/restaurants");

  const metrics = await measureClickNavigation(
    page,
    () => firstCard.click(),
    async () => {
      await expect(page).toHaveURL(/\/fr\/restaurants\/[^/]+$/, {
        timeout: 15000,
      });
      await expect(page.locator("header h1")).toBeVisible({ timeout: 15000 });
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
  assertBudget(metrics, 3000);
});
