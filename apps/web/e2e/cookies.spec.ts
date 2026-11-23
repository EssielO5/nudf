import { expect, test } from "@playwright/test";
import { API_URL, WEB_URL } from "./config";

/**
 * Audit cookies (#52, 2026-11-23) : le site public ne dépose aucun cookie et
 * ne charge aucun traceur tiers. Toute exception doit être un cookie
 * strictement nécessaire, documenté ici avec sa finalité et sa durée.
 *
 * Résultat de l'audit : aucune exception.
 */
const ESSENTIAL_COOKIES: readonly string[] = [];
const SITE_HOST = new URL(WEB_URL).host;
const API_HOST = new URL(API_URL).host;

const AUDITED_PAGES = [
  "/",
  "/fr",
  "/fr/restaurants",
  "/fr/restaurants/le-palais-beninois",
  "/fr/legal/mentions-legales",
  "/fr/legal/confidentialite",
  "/fr/legal/cookies",
  "/fr/legal/conditions-utilisation",
  "/en",
] as const;

/**
 * Contexte neuf sans service worker pour toutes les pages : en production le
 * PWA peut servir du cache et masquer un dépôt de cookie (cf. cas
 * NEXT_LOCALE historique, #52).
 */
test.use({ serviceWorkers: "block" });

function visibleCookieNames(header: string): string[] {
  return header
    .split(";")
    .map((part) => part.trim().split("=")[0] ?? "")
    .filter((name) => name !== "");
}

function unexpectedContextCookies(
  cookies: readonly { name: string }[],
): string[] {
  return cookies
    .filter((cookie) => !ESSENTIAL_COOKIES.includes(cookie.name))
    .map((cookie) => cookie.name);
}

test("aucun cookie ni traceur non essentiel sans consentement", async ({
  page,
  context,
}) => {
  const externalRequests: string[] = [];
  page.on("request", (request) => {
    const url = new URL(request.url());
    if (url.host === SITE_HOST || url.host === API_HOST) {
      return;
    }
    externalRequests.push(`${request.resourceType()} ${request.url()}`);
  });

  for (const path of AUDITED_PAGES) {
    const response = await page.goto(path);
    await page.waitForLoadState("load");

    // Aucun en-tête de cookie sur les pages web elles-mêmes.
    expect(response?.headers()["set-cookie"], path).toBeUndefined();

    // Aucun cookie visible hors allowlist des cookies strictement nécessaires.
    expect(
      visibleCookieNames(await page.evaluate(() => document.cookie)).filter(
        (name) => !ESSENTIAL_COOKIES.includes(name),
      ),
      path,
    ).toEqual([]);

    // `document.cookie` ignore les cookies HttpOnly : le contexte complet
    // tranche à chaque page, pas seulement à la fin du parcours.
    expect(unexpectedContextCookies(await context.cookies()), path).toEqual(
      [],
    );

    expect(
      await page.evaluate(() => ({
        local: localStorage.length,
        session: sessionStorage.length,
      })),
      path,
    ).toEqual({ local: 0, session: 0 });
  }

  // Seul appel déclenché par le navigateur public : le clic contact,
  // fire-and-forget, sans credentials. Il ne doit rien déposer.
  const status = await page.evaluate(async (apiUrl: string) => {
    const response = await fetch(
      `${apiUrl}/api/v1/restaurants/le-palais-beninois/click`,
      {
        method: "POST",
        credentials: "omit",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify({ target: "phone" }),
      },
    );
    return response.status;
  }, API_URL);
  // Le clic est fire-and-forget et soumis au throttle global de l'API. Un 429
  // de la suite parallèle ne change rien à l'audit : on vérifie l'absence de
  // dépôt, pas la disponibilité du compteur.
  expect([200, 429]).toContain(status);

  expect(unexpectedContextCookies(await context.cookies())).toEqual([]);

  // Aucun global de mesure d'audience tiers.
  const trackers = await page.evaluate(() =>
    ["gtag", "dataLayer", "umami", "plausible", "posthog", "fbq"].filter(
      (key) => key in window,
    ),
  );
  expect(trackers).toEqual([]);
  expect(externalRequests).toEqual([]);
});

test("l'API publique ne renvoie pas d'en-tête de session", async ({
  request,
}) => {
  const response = await request.post(
    `${API_URL}/api/v1/restaurants/le-palais-beninois/click`,
    {
      headers: { Origin: WEB_URL, Accept: "application/json" },
      data: { target: "phone" },
    },
  );

  expect([200, 429]).toContain(response.status());
  expect(response.headers()["set-cookie"]).toBeUndefined();
});

/**
 * Négatif ciblé : une arrivée directe dans l'autre locale ne doit pas déposer
 * `NEXT_LOCALE`. Le service worker peut masquer ce cas dans le parcours
 * ci-dessus, d'où un contexte neuf sans service worker et les deux sens.
 */
test("une arrivée directe dans l'autre locale ne dépose pas de cookie de langue", async ({
  browser,
}) => {
  const cases = [
    { path: "/en", locale: "fr-FR" },
    { path: "/fr", locale: "en-US" },
    { path: "/", locale: "en-US" },
  ] as const;

  for (const entry of cases) {
    const context = await browser.newContext({
      locale: entry.locale,
      serviceWorkers: "block",
    });
    const page = await context.newPage();

    try {
      await page.goto(`${WEB_URL}${entry.path}`);

      expect(
        await page.evaluate(() => document.cookie),
        entry.path,
      ).toBe("");
      expect(await context.cookies(), entry.path).toEqual([]);
    } finally {
      await context.close();
    }
  }
});

/**
 * Un cookie hérité de l'ancienne version (avant `localeCookie: false`) doit
 * être supprimé, sinon l'audit « aucun cookie » resterait faux pour les
 * visiteurs existants.
 */
test("un NEXT_LOCALE existant est supprimé", async ({ browser }) => {
  const context = await browser.newContext({
    locale: "fr-FR",
    serviceWorkers: "block",
  });

  try {
    await context.addCookies([
      { name: "NEXT_LOCALE", value: "fr", url: WEB_URL },
    ]);

    const page = await context.newPage();
    await page.goto(`${WEB_URL}/fr`);

    expect(
      (await context.cookies()).map((cookie) => cookie.name),
    ).not.toContain("NEXT_LOCALE");
    expect(await page.evaluate(() => document.cookie)).toBe("");
  } finally {
    await context.close();
  }
});
