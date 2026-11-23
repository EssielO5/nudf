import { describe, expect, it } from "vitest";
import {
  buildContentSecurityPolicy,
  buildSecurityHeaders,
  isMagicLinkPath,
} from "./security-headers";

/**
 * Politique d'en-têtes web (#53, ADR-007a §4). Le test fige les directives
 * sensibles : nonce obligatoire sur les scripts, aucune ressource tierce en
 * production, cadrage interdit, permissions navigateur limitées.
 */
const NONCE = "bm9uY2UtdGVzdA==";
const API_ORIGIN = "https://api.nudutin.test";

const PERMISSIONS_POLICY =
  "accelerometer=(), autoplay=(), camera=(), clipboard-read=(), " +
  "clipboard-write=(), display-capture=(), encrypted-media=(), fullscreen=(), " +
  "geolocation=(self), gyroscope=(), magnetometer=(), microphone=(), midi=(), " +
  "payment=(), picture-in-picture=(), publickey-credentials-get=(), serial=(), " +
  "usb=(), xr-spatial-tracking=()";

function directive(csp: string, name: string): string {
  return (
    csp
      .split(/;\s*/)
      .find((part) => part === name || part.startsWith(`${name} `)) ?? ""
  );
}

function productionPolicy(): string {
  return buildContentSecurityPolicy({
    nonce: NONCE,
    apiOrigin: API_ORIGIN,
    isDevelopment: false,
    isSecure: true,
  });
}

describe("buildContentSecurityPolicy", () => {
  it("autorise Next.js par nonce strict, sans unsafe-inline ni unsafe-eval", () => {
    const csp = productionPolicy();
    const scriptSrc = directive(csp, "script-src");

    expect(scriptSrc).toBe(
      `script-src 'self' 'nonce-${NONCE}' 'strict-dynamic'`,
    );
    expect(scriptSrc).not.toContain("unsafe-inline");
    expect(scriptSrc).not.toContain("unsafe-eval");
  });

  it("limite les ressources au site et à l'API, et interdit le cadrage", () => {
    const csp = productionPolicy();

    expect(directive(csp, "default-src")).toBe("default-src 'self'");
    expect(directive(csp, "connect-src")).toBe(
      `connect-src 'self' ${API_ORIGIN}`,
    );
    expect(directive(csp, "img-src")).toBe("img-src 'self' blob: data:");
    expect(directive(csp, "font-src")).toBe("font-src 'self'");
    expect(directive(csp, "object-src")).toBe("object-src 'none'");
    expect(directive(csp, "base-uri")).toBe("base-uri 'self'");
    expect(directive(csp, "form-action")).toBe("form-action 'self'");
    expect(directive(csp, "frame-ancestors")).toBe("frame-ancestors 'none'");
    expect(directive(csp, "upgrade-insecure-requests")).toBe(
      "upgrade-insecure-requests",
    );
  });

  /**
   * Exception documentée (docs/annexes/security-headers.md) : Next et React
   * posent des attributs `style` en ligne, qui ne peuvent pas exécuter de
   * script. Les scripts restent, eux, couverts par le nonce.
   */
  it("n'accorde unsafe-inline qu'aux styles", () => {
    const csp = productionPolicy();

    expect(directive(csp, "style-src")).toBe(
      "style-src 'self' 'unsafe-inline'",
    );
  });

  it("ouvre l'évaluation et les websockets en développement seulement", () => {
    const csp = buildContentSecurityPolicy({
      nonce: NONCE,
      apiOrigin: "http://localhost:8000",
      isDevelopment: true,
      isSecure: false,
    });

    expect(directive(csp, "script-src")).toContain("'unsafe-eval'");
    expect(directive(csp, "connect-src")).toContain("ws:");
    expect(directive(csp, "upgrade-insecure-requests")).toBe("");
  });
});

describe("buildSecurityHeaders", () => {
  it("pose les en-têtes navigateur et HSTS sur une réponse HTTPS", () => {
    const headers = buildSecurityHeaders({
      nonce: NONCE,
      apiOrigin: API_ORIGIN,
      isDevelopment: false,
      isSecure: true,
    });

    expect(headers["Content-Security-Policy"]).toBe(productionPolicy());
    expect(headers["X-Content-Type-Options"]).toBe("nosniff");
    expect(headers["X-Frame-Options"]).toBe("DENY");
    expect(headers["Referrer-Policy"]).toBe("strict-origin-when-cross-origin");
    expect(headers["Permissions-Policy"]).toBe(PERMISSIONS_POLICY);
    expect(headers["Strict-Transport-Security"]).toBe(
      "max-age=31536000; includeSubDomains; preload",
    );
  });

  it("n'envoie pas HSTS hors HTTPS", () => {
    const headers = buildSecurityHeaders({
      nonce: NONCE,
      apiOrigin: API_ORIGIN,
      isDevelopment: false,
      isSecure: false,
    });

    expect(headers["Strict-Transport-Security"]).toBeUndefined();
  });

  it("force no-referrer sur le lien magique", () => {
    const headers = buildSecurityHeaders({
      nonce: NONCE,
      apiOrigin: API_ORIGIN,
      isDevelopment: false,
      isSecure: true,
      noReferrer: true,
    });

    expect(headers["Referrer-Policy"]).toBe("no-referrer");
  });
});

describe("isMagicLinkPath", () => {
  it("reconnaît les deux locales du lien magique", () => {
    expect(isMagicLinkPath("/fr/r/jeton")).toBe(true);
    expect(isMagicLinkPath("/en/r/jeton/")).toBe(true);
  });

  it("ne confond pas une fiche ou un sous-chemin avec le lien magique", () => {
    expect(isMagicLinkPath("/fr/restaurants/le-palais-beninois")).toBe(false);
    expect(isMagicLinkPath("/fr/r/jeton/autre")).toBe(false);
  });
});
