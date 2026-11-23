import type { Page } from "@playwright/test";

/**
 * Sonde de violations CSP pour les parcours E2E (#53).
 *
 * `securitypolicyviolation` couvre aussi les blocages qui ne produisent pas de
 * message console (style, image, connexion). La sonde est posée avant le
 * premier document et survit aux navigations client.
 */
interface CspProbeWindow extends Window {
  __cspViolations?: string[];
}

export async function installCspProbe(page: Page): Promise<void> {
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

export async function cspViolations(page: Page): Promise<string[]> {
  return page.evaluate(
    () => (window as CspProbeWindow).__cspViolations ?? [],
  );
}
