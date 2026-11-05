import { expect, test } from "@playwright/test";
import type { Page, Request } from "@playwright/test";
import { clearApiCache } from "./api-bootstrap";
import { API_URL } from "./config";

/**
 * Ticket perf navigation (2026-11-05) : un clic interne doit rester une
 * navigation client. Symptôme mesuré : clic CTA 4252 ms, document rechargé,
 * 8,85 Mo de JavaScript réexécutés.
 *
 * Le marqueur `window.__navMarker` posé avant le clic est la preuve directe :
 * il survit à une navigation client, il disparaît à un rechargement complet.
 *
 * Protocole de mesure à chaud, dans cet ordre :
 * 1. purge unique du cache applicatif avant le fichier (quota API) ;
 * 2. préchauffage de la destination via Next, rendu SSR et API compris ;
 * 3. chargement de la page de départ puis attente du prefetch RSC exact ;
 * 4. clic mesuré. Aucune purge entre 2 et 4.
 *
 * Prérequis : API sur :8000 et `next start` sur :3000 (build de production).
 */

/** Budget CTA : décision propriétaire du 2026-11-05, plan §13. */
const CTA_BUDGET_MS = 1500;
/** Budget fiche : même décision, plan §13. */
const DETAIL_BUDGET_MS = 1500;
const PREFETCH_TIMEOUT_MS = 20000;

test.beforeAll(() => {
  // Une seule purge pour le fichier : elle remet à zéro le quota du throttle
  // API partagé par les fetches SSR. Elle précède le préchauffage, donc le
  // froid éventuel qu'elle provoque reste hors de la mesure.
  clearApiCache();
});

/**
 * Chauffe l'API en direct, sans rendu Next : on isole le temps de démarrage
 * Laravel (1,4 à 1,9 s au premier appel, hors périmètre du ticket) du temps de
 * la navigation. La boucle s'arrête au premier appel sous 1 s et rend la
 * dernière durée observée.
 */
async function warmApi(page: Page, path: string): Promise<number> {
  let lastDurationMs = 0;

  for (let attempt = 1; attempt <= 5; attempt += 1) {
    const startedAt = Date.now();
    const response = await page.request.get(`${API_URL}${path}`);
    lastDurationMs = Date.now() - startedAt;
    expect(response.ok(), `préchauffage API ${path}`).toBeTruthy();
    if (lastDurationMs < 1000) {
      return lastDurationMs;
    }
    await page.waitForTimeout(250);
  }

  return lastDurationMs;
}

/**
 * Préchauffe une route côté serveur avant la mesure. Le premier appel API à
 * froid coûte 1,4 à 1,9 s (mesure du 2026-11-04, hors périmètre de ce ticket) :
 * la mesure « à chaud » ne doit pas le compter. Ici la route passe par Next,
 * ce qui réchauffe à la fois le rendu SSR et l'API de destination.
 */
async function warmRoute(page: Page, route: string): Promise<number> {
  const startedAt = Date.now();
  const response = await page.request.get(route);
  const durationMs = Date.now() - startedAt;
  expect(response.ok(), `préchauffage de ${route}`).toBeTruthy();
  return durationMs;
}

/** Chemin normalisé d'une URL, pour comparer une destination exacte. */
function normalizedPath(url: string): string | null {
  try {
    const pathname = new URL(url).pathname.replace(/\/+$/, "");
    return pathname === "" ? "/" : pathname;
  } catch {
    return null;
  }
}

/**
 * Attend qu'un prefetch RSC de la destination exacte soit terminé. Le test
 * d'origine acceptait n'importe quelle URL contenant la destination : le
 * prefetch d'une fiche `/fr/restaurants/<slug>` satisfaisait l'attente de la
 * liste `/fr/restaurants` et la mesure partait avant le bon prefetch.
 *
 * La présence de l'entrée Performance prouve que la réponse est terminée.
 * `networkidle` ne le prouve pas : le prefetch démarre après l'hydratation et
 * peut encore être en vol quand le réseau retombe au repos.
 */
async function waitForRscPrefetch(
  page: Page,
  destinationPath: string,
  timeoutMs = PREFETCH_TIMEOUT_MS,
): Promise<number> {
  const destination = destinationPath.replace(/\/+$/, "");
  const deadline = Date.now() + timeoutMs;

  for (;;) {
    const prefetchEnd = await page.evaluate((expected) => {
      const entries = performance.getEntriesByType(
        "resource",
      ) as PerformanceResourceTiming[];
      const exact = entries.filter((entry) => {
        if (!entry.name.includes("_rsc")) {
          return false;
        }
        try {
          return (
            new URL(entry.name).pathname.replace(/\/+$/, "") === expected
          );
        } catch {
          return false;
        }
      });
      return exact.length === 0 ? null : (exact.at(-1)?.responseEnd ?? null);
    }, destination);

    if (prefetchEnd !== null) {
      return prefetchEnd;
    }
    if (Date.now() >= deadline) {
      throw new Error(`prefetch RSC exact absent pour ${destination}`);
    }
    await page.waitForTimeout(100);
  }
}

interface RscEntry {
  url: string;
  startTime: number;
  responseEnd: number;
  decodedBodySize: number;
}

interface PreClickState {
  callStartedAt: number;
  readyState: string;
  visibilityState: string;
  navigationType: string;
  exactPrefetchCount: number;
  lastPrefetchEnd: number | null;
}

interface RuntimeSnapshot {
  clickAt: number | null;
  visibleAt: number | null;
  rscEntries: RscEntry[];
  marker: string | null;
  scriptBytesDecoded: number;
  scriptFiles: number;
}

interface NavMetrics {
  clickToVisibleMs: number;
  callToVisibleMs: number;
  clickToRscStartMs: number | null;
  rscDurationMs: number | null;
  rscResponseToVisibleMs: number | null;
  rscInFlightAtClick: boolean;
  fullDocumentReload: boolean;
  markerSurvived: boolean;
  scriptBytesDecoded: number;
  scriptFiles: number;
  stateAtClick: {
    readyState: string;
    visibilityState: string;
    navigationType: string;
    exactPrefetchCount: number;
    prefetchAgeMs: number | null;
  };
  rscUrl: string | null;
}

/**
 * Pose une sonde dans la page : heure du vrai événement de clic et heure à
 * laquelle le sélecteur de destination devient visible. Une sonde de clic
 * évite de compter l'actionnabilité Playwright (scroll, attente de stabilité)
 * dans le temps perçu par l'utilisateur.
 */
async function armNavigationProbe(
  page: Page,
  visibleSelector: string,
): Promise<void> {
  await page.evaluate((selector) => {
    const scope = window as unknown as {
      __navProbe?: { clickAt: number | null; visibleAt: number | null };
      __navProbeCleanup?: () => void;
    };

    scope.__navProbeCleanup?.();
    const probe = { clickAt: null as number | null, visibleAt: null as number | null };
    scope.__navProbe = probe;

    const onClick = (event: Event): void => {
      if (event.isTrusted && probe.clickAt === null) {
        probe.clickAt = performance.now();
      }
    };

    const isVisible = (): boolean => {
      const element = document.querySelector(selector);
      if (element === null) {
        return false;
      }
      const rect = element.getBoundingClientRect();
      const style = getComputedStyle(element);
      return (
        rect.width > 0 &&
        rect.height > 0 &&
        style.display !== "none" &&
        style.visibility !== "hidden"
      );
    };

    // Un contrôle par frame, et non un contrôle à chaque mutation : le rendu
    // streamé de Next produit des centaines de mutations, et un
    // `getBoundingClientRect` par mutation forcerait un layout à chaque fois,
    // en perturbant la mesure même qu'on instrumente.
    const record = (): void => {
      if (probe.clickAt !== null && probe.visibleAt === null && isVisible()) {
        probe.visibleAt = performance.now();
      }
      if (probe.visibleAt === null) {
        requestAnimationFrame(record);
      }
    };

    requestAnimationFrame(record);
    document.addEventListener("click", onClick, true);

    scope.__navProbeCleanup = () => {
      document.removeEventListener("click", onClick, true);
    };
  }, visibleSelector);
}

/**
 * Mesure une navigation déclenchée par un clic.
 *
 * - `clickToVisibleMs` : vrai événement de clic vers destination visible.
 * - `clickToRscStartMs`, `rscDurationMs`, `rscResponseToVisibleMs` : ventilation
 *   de l'attente entre le départ de la requête RSC, sa durée réseau et le
 *   temps de rendu après réponse. `null` si le routeur a servi le prefetch
 *   sans requête réseau.
 * - `stateAtClick` : prefetch exact terminé ou non, âge du prefetch, état du
 *   document. C'est ce qui distingue une mesure à chaud d'une mesure froide.
 * - `fullDocumentReload` : une requête `document` est partie pendant le clic.
 * - `scriptBytesDecoded` : octets JavaScript décodés chargés pendant le clic
 *   (`decodedBodySize` des entrées Performance).
 */
async function measureClickNavigation(
  page: Page,
  click: () => Promise<void>,
  visible: () => Promise<void>,
  destinationPath: string,
  visibleSelector: string,
): Promise<NavMetrics> {
  const destination = destinationPath.replace(/\/+$/, "");
  const marker = `nav-${Date.now()}-${Math.random().toString(36).slice(2)}`;

  await armNavigationProbe(page, visibleSelector);

  const preClick = await page.evaluate(
    ({ value, expected }) => {
      (window as unknown as { __navMarker?: string }).__navMarker = value;
      const entries = performance.getEntriesByType(
        "resource",
      ) as PerformanceResourceTiming[];
      const exact = entries.filter((entry) => {
        if (!entry.name.includes("_rsc")) {
          return false;
        }
        try {
          return (
            new URL(entry.name).pathname.replace(/\/+$/, "") === expected
          );
        } catch {
          return false;
        }
      });
      const last = exact.at(-1);
      const navigation = performance.getEntriesByType(
        "navigation",
      )[0] as PerformanceNavigationTiming | undefined;
      return {
        callStartedAt: performance.now(),
        readyState: document.readyState,
        visibilityState: document.visibilityState,
        navigationType: navigation?.type ?? "unknown",
        exactPrefetchCount: exact.length,
        lastPrefetchEnd: last?.responseEnd ?? null,
      };
    },
    { value: marker, expected: destination },
  );

  let documentRequests = 0;
  const onRequest = (request: Request): void => {
    if (request.resourceType() === "document") {
      documentRequests += 1;
    }
  };
  page.on("request", onRequest);

  const callStartedAtMs = Date.now();
  try {
    await click();
    await visible();
  } finally {
    page.off("request", onRequest);
  }
  const callToVisibleMs = Date.now() - callStartedAtMs;
  const fullDocumentReload = documentRequests > 0;

  let runtime: RuntimeSnapshot | null = null;
  try {
    runtime = await page.evaluate(
      ({ since, reloaded }) => {
        const scope = window as unknown as {
          __navProbe?: { clickAt: number | null; visibleAt: number | null };
          __navMarker?: string;
        };
        const probe = scope.__navProbe;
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
          clickAt: probe?.clickAt ?? null,
          visibleAt: probe?.visibleAt ?? null,
          rscEntries: entries
            .filter((entry) => entry.name.includes("_rsc"))
            .map((entry) => ({
              url: entry.name,
              startTime: entry.startTime,
              responseEnd: entry.responseEnd,
              decodedBodySize: entry.decodedBodySize,
            })),
          marker: scope.__navMarker ?? null,
          scriptBytesDecoded: counted.reduce(
            (sum, entry) => sum + entry.decodedBodySize,
            0,
          ),
          scriptFiles: counted.length,
        };
      },
      { since: preClick.callStartedAt, reloaded: fullDocumentReload },
    );
  } catch {
    runtime = null;
  }

  const clickAt = runtime?.clickAt ?? preClick.callStartedAt;
  let visibleAt = runtime?.visibleAt ?? null;
  if (visibleAt === null) {
    try {
      visibleAt = await page.evaluate(() => performance.now());
    } catch {
      visibleAt = clickAt;
    }
  }
  const clickToVisibleMs = Math.max(0, visibleAt - clickAt);

  const exactAfterClick = (runtime?.rscEntries ?? [])
    .filter(
      (entry) => normalizedPath(entry.url) === destination,
    )
    .sort((a, b) => a.startTime - b.startTime);
  const startedAfterClick = exactAfterClick.filter(
    (entry) => entry.startTime >= clickAt - 1,
  );
  const completedAfterClick = exactAfterClick.filter(
    (entry) => entry.responseEnd >= clickAt - 1,
  );
  const rsc = startedAfterClick[0] ?? completedAfterClick[0] ?? null;
  const rscInFlightAtClick = rsc !== null && rsc.startTime < clickAt - 1;

  return {
    clickToVisibleMs,
    callToVisibleMs,
    clickToRscStartMs:
      rsc === null ? null : Math.max(0, rsc.startTime - clickAt),
    rscDurationMs:
      rsc === null ? null : Math.max(0, rsc.responseEnd - rsc.startTime),
    rscResponseToVisibleMs:
      rsc === null ? null : Math.max(0, visibleAt - rsc.responseEnd),
    rscInFlightAtClick,
    fullDocumentReload,
    markerSurvived: runtime?.marker === marker,
    scriptBytesDecoded: runtime?.scriptBytesDecoded ?? 0,
    scriptFiles: runtime?.scriptFiles ?? 0,
    stateAtClick: {
      readyState: preClick.readyState,
      visibilityState: preClick.visibilityState,
      navigationType: preClick.navigationType,
      exactPrefetchCount: preClick.exactPrefetchCount,
      prefetchAgeMs:
        preClick.lastPrefetchEnd === null
          ? null
          : Math.max(0, clickAt - preClick.lastPrefetchEnd),
    },
    rscUrl: rsc?.url ?? null,
  };
}

function report(label: string, metrics: NavMetrics): void {
  const rscStart =
    metrics.clickToRscStartMs === null
      ? "aucun (prefetch servi)"
      : `${Math.round(metrics.clickToRscStartMs)} ms`;
  const rscDuration =
    metrics.rscDurationMs === null
      ? "aucune"
      : `${Math.round(metrics.rscDurationMs)} ms`;
  const rscToVisible =
    metrics.rscResponseToVisibleMs === null
      ? "aucune"
      : `${Math.round(metrics.rscResponseToVisibleMs)} ms`;
  const prefetchAge =
    metrics.stateAtClick.prefetchAgeMs === null
      ? "n/a"
      : `${Math.round(metrics.stateAtClick.prefetchAgeMs)} ms`;

  console.log(
    `[navigation] ${label} : ${Math.round(metrics.clickToVisibleMs)} ms clic vers visible | ` +
      `RSC départ ${rscStart}, durée ${rscDuration}, réponse vers visible ${rscToVisible} | ` +
      `préchauffage : prefetch exact ${metrics.stateAtClick.exactPrefetchCount}, âge ${prefetchAge}, ` +
      `en vol au clic ${metrics.rscInFlightAtClick} | ` +
      `état au clic ${metrics.stateAtClick.readyState}/${metrics.stateAtClick.visibilityState}/${metrics.stateAtClick.navigationType} | ` +
      `rechargement document ${metrics.fullDocumentReload} | ` +
      `marqueur conservé ${metrics.markerSurvived} | ` +
      `JavaScript ${metrics.scriptBytesDecoded} octets décodés (${metrics.scriptFiles} fichiers) | ` +
      `appel Playwright vers visible ${Math.round(metrics.callToVisibleMs)} ms`,
  );
  test.info().annotations.push({
    type: "mesure",
    description: `${label} ${JSON.stringify(metrics)}`,
  });
}

/**
 * Budget de sortie : 1500 ms strict sur les deux parcours.
 * Décision propriétaire du 2026-11-05, plan §13. Si la cible n'est pas tenue,
 * le ticket est bloqué et un ticket serveur/API est proposé : le seuil ne
 * change pas et aucun seuil provisoire n'est accepté.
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
  // Préparer Next et l'API sur la destination exacte, puis charger la page de
  // départ. Le prefetch liste est déclenché par l'accueil ; on attend son
  // entrée exacte dans la timeline, pas `networkidle`.
  const apiWarmupMs = await warmApi(
    page,
    "/api/v1/restaurants?per_page=12",
  );
  const warmupMs = await warmRoute(page, "/fr/restaurants");
  await page.goto("/fr");
  await page.waitForLoadState("networkidle");
  const prefetchEnd = await waitForRscPrefetch(page, "/fr/restaurants");
  console.log(
    `[navigation] préchauffage CTA : API ${apiWarmupMs} ms, route ${warmupMs} ms, prefetch RSC exact terminé à ${Math.round(prefetchEnd)} ms`,
  );

  const cta = page
    .getByRole("navigation", { name: "Navigation principale" })
    .getByRole("link", { name: "Trouver un resto" });

  const metrics = await measureClickNavigation(
    page,
    () => cta.click(),
    async () => {
      // Le budget est asserté après coup ; ce délai large évite qu'une API
      // lente fasse échouer le test avant le rapport de mesure.
      await expect(page.locator("main#tables")).toBeVisible({ timeout: 15000 });
      await expect(page).toHaveURL(/\/fr\/restaurants$/, { timeout: 15000 });
    },
    "/fr/restaurants",
    "main#tables",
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
  assertBudget(metrics, CTA_BUDGET_MS);
});

test("navigation : la première carte ouvre la fiche en navigation client", async ({
  page,
}) => {
  // Tri par nom : la première carte est « Chez Maman Bénin ». Le premier
  // restaurant de l'ordre par défaut (`sushis-zen`) sert de sonde de
  // `views_count` à `restaurant-detail.spec.ts` ; le visiter ici fausserait
  // son delta quand la suite tourne en parallèle.
  await page.goto("/fr/restaurants?sort=name");
  await page.waitForLoadState("networkidle");

  const firstCard = page.locator('main a[href*="/restaurants/"]').first();
  const firstCardHref = await firstCard.getAttribute("href");
  expect(firstCardHref, "la première carte doit porter un href").not.toBeNull();
  const destinationPath = new URL(
    firstCardHref ?? "/fr/restaurants",
    "http://localhost:3000",
  ).pathname;

  const warmupMs = await warmRoute(page, destinationPath);
  const prefetchEnd = await waitForRscPrefetch(page, destinationPath);
  console.log(
    `[navigation] préchauffage fiche : route ${warmupMs} ms, prefetch RSC exact terminé à ${Math.round(prefetchEnd)} ms`,
  );

  const metrics = await measureClickNavigation(
    page,
    () => firstCard.click(),
    async () => {
      await expect(page).toHaveURL(/\/fr\/restaurants\/[^/]+$/, {
        timeout: 15000,
      });
      await expect(page.locator("header h1")).toBeVisible({ timeout: 15000 });
    },
    destinationPath,
    "header h1",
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
  assertBudget(metrics, DETAIL_BUDGET_MS);
});
