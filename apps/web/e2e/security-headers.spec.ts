import { expect, test } from "@playwright/test";
import type { Response } from "@playwright/test";
import { clearApiCache } from "./api-bootstrap";
import { WEB_URL } from "./config";
import { cspViolations, installCspProbe } from "./csp";

/**
 * En-têtes de sécurité navigateur (#53, ADR-007a §4).
 *
 * Prérequis : API sur :8000 et `next start` sur :3000 (build de production).
 * La CSP est vérifiée sur les réponses réelles, sur la nonce des scripts
 * inline et sur l'absence de violation pendant les parcours critiques. Le cas
 * HTTPS de HSTS n'est pas simulable sur le serveur local en HTTP : il est
 * couvert par le test Feature de l'API et par la politique Vitest.
 */

const HSTS = "max-age=31536000; includeSubDomains; preload";
const REFERRER_DEFAULT = "strict-origin-when-cross-origin";

/**
 * Timeouts d'orchestration, pas des budgets d'acceptation (ADR-016) : ils
 * bornent l'attente d'un enregistrement PWA ou d'un refus de cadrage, sans
 * mesurer une performance.
 */
const PWA_REGISTRATION_TIMEOUT_MS = 15000;
const FRAME_BLOCK_TIMEOUT_MS = 10000;

/** Directive CSP isolée, pour ne pas confondre script et style. */
function directive(csp: string, name: string): string {
  return (
    csp
      .split(/;\s*/)
      .find((part) => part === name || part.startsWith(`${name} `)) ?? ""
  );
}

/**
 * En-têtes communs à toutes les réponses web. Le lien magique change le seul
 * referrer, d'où le paramètre explicite.
 */
function expectSecurityHeaders(
  response: Response | null,
  path: string,
  referrerPolicy: string = REFERRER_DEFAULT,
): string {
  expect(response, path).not.toBeNull();
  const headers = response!.headers();
  const csp = headers["content-security-policy"] ?? "";

  expect(headers["x-content-type-options"], path).toBe("nosniff");
  expect(headers["x-frame-options"], path).toBe("DENY");
  expect(headers["referrer-policy"], path).toBe(referrerPolicy);
  expect(headers["permissions-policy"], path).toContain("camera=()");
  expect(headers["permissions-policy"], path).toContain("microphone=()");
  expect(headers["permissions-policy"], path).toContain("notifications=()");
  expect(headers["permissions-policy"], path).toContain("geolocation=(self)");
  expect(csp, path).toContain("frame-ancestors 'none'");
  expect(csp, path).toContain("'strict-dynamic'");
  expect(csp, path).toMatch(/'nonce-[A-Za-z0-9+/=_-]+'/);

  // Le serveur E2E est un build de production : HSTS est forcé même en HTTP
  // local, où le navigateur l'ignore (RFC 6797 §8.1). Un déploiement HTTPS le
  // reçoit de la même façon, sans dépendre de `X-Forwarded-Proto`.
  expect(headers["strict-transport-security"], path).toBe(HSTS);

  return csp;
}

/**
 * Next.js pose un nonce sur ses scripts inline (hydratation et données de
 * vol). Le JSON-LD est un bloc de données non exécuté : il reste sans nonce,
 * et le navigateur ne le bloque pas.
 */
function expectExecutableScriptsNonced(html: string, nonce: string): void {
  const tags = [...html.matchAll(/<script\b[^>]*>/g)].map((match) => match[0]);
  const executable = tags.filter(
    (tag) => !tag.includes('type="application/ld+json"'),
  );

  expect(executable.length).toBeGreaterThan(0);
  for (const tag of executable) {
    expect(tag, tag).toContain(`nonce="${nonce}"`);
  }
}

function nonceFrom(csp: string): string {
  const nonce = csp.match(/'nonce-([A-Za-z0-9+/=_-]+)'/)?.[1];
  expect(nonce).toBeTruthy();
  return nonce ?? "";
}

test.beforeEach(() => {
  // Les parcours ci-dessous enchaînent plusieurs rendus SSR : on part d'un
  // quota API propre pour ne pas mesurer un 429 hérité (cf. journey.spec.ts).
  clearApiCache();
});

test("en-têtes de sécurité sur l'accueil, la liste et la fiche", async ({
  page,
}) => {
  for (const path of [
    "/fr",
    "/fr/restaurants",
    "/fr/restaurants/le-palais-beninois",
  ]) {
    const response = await page.goto(path);
    const csp = expectSecurityHeaders(response, path);
    const scriptSrc = directive(csp, "script-src");

    expect(nonceFrom(csp), path).toBeTruthy();
    expect(scriptSrc, path).not.toContain("unsafe-inline");
    expect(scriptSrc, path).not.toContain("unsafe-eval");
  }
});

test("tous les scripts exécutables portent la nonce de la CSP", async ({
  page,
}) => {
  const path = "/fr/restaurants/le-palais-beninois";
  const response = await page.goto(path);
  const nonce = nonceFrom(expectSecurityHeaders(response, path));
  const html = (await response!.text()).replace(/\s+/g, " ");

  expectExecutableScriptsNonced(html, nonce);

  // Le JSON-LD du restaurant est bien présent, hors scripts exécutables.
  expect(html).toContain('type="application/ld+json"');
});

/**
 * La 404 applicative sous une locale est dynamique : ses scripts portent la
 * nonce de la requête. La 404 globale prérendue de Next n'est plus servie pour
 * un chemin inconnu sous `/fr` (route attrape-tout, #53).
 */
test("un chemin inconnu rend la 404 applicative sous CSP", async ({ page }) => {
  await installCspProbe(page);

  const path = "/fr/chemin-inconnu-53";
  const response = await page.goto(path);

  expect(response?.status()).toBe(404);

  const nonce = nonceFrom(expectSecurityHeaders(response, path));
  const html = (await response!.text()).replace(/\s+/g, " ");

  expectExecutableScriptsNonced(html, nonce);
  expect(await cspViolations(page)).toEqual([]);
});

/**
 * Parcours critique sous CSP : le clic géoloc prouve que React est hydraté,
 * puis la navigation client, la fiche et le clic contact ne doivent produire
 * aucune violation (script, style, image, connexion API).
 */
test("les parcours publics ne produisent aucune violation CSP", async ({
  page,
}) => {
  await installCspProbe(page);

  await page.goto("/fr");
  await page.getByRole("button", { name: "Autour de moi" }).click();
  await expect(page).toHaveURL(/\/fr\/restaurants\?lat=.*&lng=.*/);

  await page.getByRole("link", { name: /Le Palais Béninois/ }).click();
  await expect(page).toHaveURL(/\/fr\/restaurants\/le-palais-beninois/);
  await expect(page.getByRole("heading", { name: "Menu" })).toBeVisible();

  await page.waitForLoadState("networkidle");
  await page.getByRole("link", { name: "+2290000000001" }).click();

  expect(await cspViolations(page)).toEqual([]);
});

/**
 * La PWA doit continuer à s'enregistrer : `worker-src 'self'` autorise le
 * service worker et `strict-dynamic` laisse le bootstrap charger ses chunks.
 */
test("le service worker PWA s'enregistre sous CSP", async ({ page }) => {
  await installCspProbe(page);
  await page.goto("/fr");

  await expect
    .poll(
      () =>
        page.evaluate(async () => {
          if (!("serviceWorker" in navigator)) {
            return 0;
          }
          return (await navigator.serviceWorker.getRegistrations()).length;
        }),
      { timeout: PWA_REGISTRATION_TIMEOUT_MS },
    )
    .toBeGreaterThan(0);

  expect(await cspViolations(page)).toEqual([]);
});

test("le lien magique garde no-store et no-referrer", async ({ page }) => {
  // Jeton volontairement invalide : seul le contrat d'en-têtes est testé ici,
  // le parcours complet du lien réel vit dans restaurateur.spec.ts.
  const path = "/fr/r/jeton-e2e-invalide";
  const response = await page.goto(path);

  expectSecurityHeaders(response, path, "no-referrer");

  const headers = response!.headers();
  expect(headers["cache-control"]).toContain("no-store");
  expect(headers["x-robots-tag"]).toContain("noindex");
});

/**
 * Le middleware normalise les barres obliques finales par rewrite, pas par
 * 308 : le routeur Next réécrit la destination d'une redirection de middleware
 * sur ces chemins. La variante doit rester non cacheable et sans referrer.
 */
test("le lien magique avec barre oblique finale reste non cacheable et sans referrer", async ({
  request,
}) => {
  const path = "/fr/r/jeton-e2e-invalide/";
  const response = await request.get(path, { maxRedirects: 0 });

  expect(response.status()).toBe(200);

  const headers = response.headers();
  expect(headers["cache-control"]).toContain("no-store");
  expect(headers["referrer-policy"]).toBe("no-referrer");
  expect(headers["x-robots-tag"]).toContain("noindex");
});

/**
 * Un scan demande des chemins racine à extension (`/wp-login.php`). Ils
 * passent désormais par le middleware, qui redirige vers la 404 applicative
 * localisée : statut 404, nonce et en-têtes complets.
 */
test("un chemin racine inconnu à extension reçoit les en-têtes", async ({
  page,
}) => {
  await installCspProbe(page);

  const path = "/wp-login.php";
  const response = await page.goto(path);

  expect(response?.status()).toBe(404);

  const nonce = nonceFrom(expectSecurityHeaders(response, path));
  const html = (await response!.text()).replace(/\s+/g, " ");

  expectExecutableScriptsNonced(html, nonce);
  expect(await cspViolations(page)).toEqual([]);
});

/**
 * Les assets racine restent hors middleware : une redirection next-intl vers
 * `/fr/sw.js` casserait le service worker et les images.
 */
test("les assets racine ne sont pas redirigés par le middleware", async ({
  request,
}) => {
  for (const path of [
    "/sw.js",
    "/images/maquis-hero.jpg",
    "/robots.txt",
    "/manifest.webmanifest",
    "/icon.svg",
    "/icon-192.png",
  ]) {
    const response = await request.get(path, { maxRedirects: 0 });

    expect(response.status(), path).toBe(200);
    expect(response.url(), path).not.toContain("/fr/");
  }
});

test("n'expose pas la pile serveur dans X-Powered-By", async ({ page }) => {
  const response = await page.goto("/fr");

  expect(response!.headers()["x-powered-by"]).toBeUndefined();
});

test("une page ne peut pas être chargée dans une iframe", async ({ page }) => {
  // Document hôte de même origine : `frame-ancestors 'none'` doit refuser
  // même un parent de confiance.
  const host = await page.goto("/fr/legal/mentions-legales");
  expect(host?.ok()).toBeTruthy();

  const blocked = page.waitForEvent("console", {
    predicate: (message) =>
      /frame-ancestors|Refused to frame/i.test(message.text()),
    timeout: FRAME_BLOCK_TIMEOUT_MS,
  });

  await page.setContent(
    `<iframe id="probe" title="probe" src="${WEB_URL}/fr"></iframe>`,
  );

  await blocked;

  const framedBody = await page
    .locator("#probe")
    .evaluate((element) => {
      const frame = element as HTMLIFrameElement;
      return frame.contentDocument?.body?.innerHTML ?? "";
    });
  expect(framedBody).toBe("");
});

/**
 * Le refus est prouvé par la politique elle-même : `featurePolicy` expose
 * l'allowlist effective du document, et seule la présence de l'en-tête fait
 * passer caméra et micro de `true` à `false`. L'API Permissions ne distingue
 * pas : Chrome renvoie déjà `denied` par défaut. `getUserMedia` confirme le
 * refus runtime, et la géolocalisation reste autorisée pour « Autour de moi »
 * (ADR-002).
 */
test("la caméra et le microphone sont refusés", async ({ page }) => {
  await page.goto("/fr");

  const policy = await page.evaluate(() => {
    const featurePolicy = (
      document as Document & {
        featurePolicy?: { allowsFeature(feature: string): boolean };
      }
    ).featurePolicy;

    return {
      camera: featurePolicy?.allowsFeature("camera") ?? null,
      microphone: featurePolicy?.allowsFeature("microphone") ?? null,
      geolocation: featurePolicy?.allowsFeature("geolocation") ?? null,
    };
  });

  // `featurePolicy` est déprécié mais disponible dans Edge ; si un navigateur
  // le retire, ce test doit être adapté, pas supprimé.
  expect(policy.camera).toBe(false);
  expect(policy.microphone).toBe(false);
  expect(policy.geolocation).toBe(true);

  const media = await page.evaluate(async () => {
    if (!navigator.mediaDevices?.getUserMedia) {
      return "unsupported";
    }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({
        video: true,
        audio: true,
      });
      stream.getTracks().forEach((track) => track.stop());
      return "granted";
    } catch (error) {
      return error instanceof DOMException ? error.name : "error";
    }
  });

  expect(media).toBe("NotAllowedError");
});
