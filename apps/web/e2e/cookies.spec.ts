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

/**
 * Négatif ciblé : une arrivée directe sur `/en` avec un navigateur en français
 * ne doit pas déposer `NEXT_LOCALE`. Le service worker peut masquer ce cas
 * dans le parcours ci-dessus, d'où un contexte neuf sans service worker.
 */
test("une arrivée directe dans l'autre locale ne dépose pas de cookie de langue", async ({
  browser,
}) => {
  const context = await browser.newContext({ locale: "fr-FR" });
  const page = await context.newPage();

  try {
    await page.goto(`${WEB_URL}/en`);

    expect(await page.evaluate(() => document.cookie)).toBe("");
    expect(await context.cookies()).toEqual([]);
  } finally {
    await context.close();
  }
});
