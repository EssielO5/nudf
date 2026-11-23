import { expect, test } from "@playwright/test";
import type { Page, Response } from "@playwright/test";
import { clearApiCache } from "./api-bootstrap";
import { WEB_URL } from "./config";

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

/**
 * Timeouts d'orchestration, pas des budgets d'acceptation (ADR-016) : ils
 * bornent l'attente d'un enregistrement PWA ou d'un refus de cadrage, sans
 * mesurer une performance.
 */
const PWA_REGISTRATION_TIMEOUT_MS = 15000;
const FRAME_BLOCK_TIMEOUT_MS = 10000;

interface CspProbeWindow extends Window {
  __cspViolations?: string[];
}

/** Directive CSP isolée, pour ne pas confondre script et style. */
function directive(csp: string, name: string): string {
  return (
    csp
      .split(/;\s*/)
      .find((part) => part === name || part.startsWith(`${name} `)) ?? ""
  );
}

/** CSP et en-têtes communs à toutes les pages publiques. */
function expectSecurityHeaders(response: Response | null, path: string): string {
  expect(response, path).not.toBeNull();
  const headers = response!.headers();
  const csp = headers["content-security-policy"] ?? "";

  expect(headers["x-content-type-options"], path).toBe("nosniff");
  expect(headers["x-frame-options"], path).toBe("DENY");
  expect(headers["referrer-policy"], path).toBe(
    "strict-origin-when-cross-origin",
  );
  expect(headers["permissions-policy"], path).toContain("camera=()");
  expect(headers["permissions-policy"], path).toContain("microphone=()");
  expect(headers["permissions-policy"], path).toContain("geolocation=(self)");
  expect(csp, path).toContain("frame-ancestors 'none'");
  expect(csp, path).toContain("'strict-dynamic'");
  expect(csp, path).toMatch(/'nonce-[A-Za-z0-9+/=_-]+'/);

  if (new URL(WEB_URL).protocol === "https:") {
    expect(headers["strict-transport-security"], path).toBe(HSTS);
  } else {
    // Serveur local en HTTP : HSTS n'a pas de sens et ne doit pas être envoyé.
    expect(headers["strict-transport-security"], path).toBeUndefined();
  }

  return csp;
}

/**
 * Installe une sonde avant tout document : elle collecte les violations CSP,
 * y compris celles qui ne produisent pas de message console.
 */
async function installCspProbe(page: Page): Promise<void> {
  await page.addInitScript(() => {
    const probe = window as CspProbeWindow;
    probe.__cspViolations = [];
    document.addEventListener("securitypolicyviolation", (event) => {
      probe.__cspViolations?.push(
        `${event.violatedDirective} ${event.blockedURI}`,
      );
    });
  });
}

async function cspViolations(page: Page): Promise<string[]> {
  return page.evaluate(
    () => (window as CspProbeWindow).__cspViolations ?? [],
  );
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
    const nonce = csp.match(/'nonce-([A-Za-z0-9+/=_-]+)'/)?.[1];

    expect(nonce, path).toBeTruthy();
    expect(directive(csp, "script-src"), path).not.toContain("unsafe-inline");
    expect(directive(csp, "script-src"), path).not.toContain("unsafe-eval");
  }
});

/**
 * Next.js pose un nonce sur ses scripts inline (hydratation et données de
 * vol). Le JSON-LD est un bloc de données non exécuté : il reste sans nonce,
 * et le navigateur ne le bloque pas.
 */
test("tous les scripts exécutables portent la nonce de la CSP", async ({
  page,
}) => {
  const response = await page.goto("/fr/restaurants/le-palais-beninois");
  const csp = expectSecurityHeaders(response, "/fr/restaurants/le-palais-beninois");
  const nonce = csp.match(/'nonce-([A-Za-z0-9+/=_-]+)'/)?.[1];

  expect(nonce).toBeTruthy();

  const html = (await response!.text()).replace(/\s+/g, " ");
  const scriptTags = [...html.matchAll(/<script\b[^>]*>/g)].map(
    (match) => match[0],
  );
  const executable = scriptTags.filter(
    (tag) => !tag.includes('type="application/ld+json"'),
  );

  expect(executable.length).toBeGreaterThan(0);
  for (const tag of executable) {
    expect(tag, tag).toContain(`nonce="${nonce}"`);
  }

  // Le JSON-LD du restaurant est bien présent, hors scripts exécutables.
  expect(html).toContain('type="application/ld+json"');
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
  const response = await page.goto("/fr/r/jeton-e2e-invalide");
  const headers = response!.headers();

  expect(headers["cache-control"]).toContain("no-store");
  expect(headers["referrer-policy"]).toBe("no-referrer");
  expect(headers["x-robots-tag"]).toContain("noindex");
  expect(headers["x-content-type-options"]).toBe("nosniff");
  expect(headers["content-security-policy"]).toContain(
    "frame-ancestors 'none'",
  );
});

test("une page ne peut pas être chargée dans une iframe", async ({ page }) => {
  // Document hôte de même origine : `frame-ancestors 'none'` doit refuser
  // même un parent de confiance.
  await page.goto("/fr/legal/mentions-legales");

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
 * Le refus de caméra et de micro est vérifié par la politique de permissions
 * elle-même (en-tête) et par le refus runtime du navigateur. La géolocalisation
 * reste autorisée pour « Autour de moi », seule permission utile (ADR-002).
 */
test("la caméra et le microphone sont refusés", async ({ page }) => {
  await page.goto("/fr");

  const result = await page.evaluate(async () => {
    const media = navigator.mediaDevices;
    if (!media?.getUserMedia) {
      return "unsupported";
    }
    try {
      const stream = await media.getUserMedia({ video: true, audio: true });
      stream.getTracks().forEach((track) => track.stop());
      return "granted";
    } catch (error) {
      return error instanceof DOMException ? error.name : "error";
    }
  });

  expect(result).toBe("NotAllowedError");
});
