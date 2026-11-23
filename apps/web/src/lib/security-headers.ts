/**
 * En-têtes de sécurité des réponses web (#53, ADR-007a §4).
 *
 * La CSP repose sur un nonce par requête. Next.js lit `Content-Security-Policy`
 * dans les en-têtes de la requête et pose ce nonce sur les scripts inline de
 * l'hydratation et des données de vol ; `strict-dynamic` laisse ensuite les
 * chunks chargés par ces scripts autorisés. Aucune source tierce n'est
 * nécessaire aujourd'hui, d'où des directives locales.
 *
 * Exceptions documentées dans `docs/annexes/security-headers.md` :
 * - `style-src 'unsafe-inline'` : Next et React posent des attributs `style`
 *   en ligne, qui ne peuvent pas exécuter de script ;
 * - en développement seulement, `'unsafe-eval'` et les websockets du HMR.
 */

export const HSTS = "max-age=31536000; includeSubDomains; preload";

/**
 * Géolocalisation seule utile : « Autour de moi » (ADR-002) la consomme côté
 * navigateur, sans persistance serveur. Caméra, micro, paiement et le reste
 * sont refusés au strict nécessaire.
 */
export const PERMISSIONS_POLICY =
  "accelerometer=(), autoplay=(), camera=(), clipboard-read=(), " +
  "clipboard-write=(), display-capture=(), encrypted-media=(), fullscreen=(), " +
  "geolocation=(self), gyroscope=(), magnetometer=(), microphone=(), midi=(), " +
  "payment=(), picture-in-picture=(), publickey-credentials-get=(), serial=(), " +
  "usb=(), xr-spatial-tracking=()";

/** Lien magique restaurateur : `/fr/r/{slug}` ou `/en/r/{slug}` (ADR-010). */
const MAGIC_LINK_PATH = /^\/(?:fr|en)\/r\/[^/]+\/?$/;

export interface SecurityHeaderOptions {
  nonce: string;
  apiOrigin: string;
  isDevelopment: boolean;
  isSecure: boolean;
  noReferrer?: boolean;
}

export function isMagicLinkPath(pathname: string): boolean {
  return MAGIC_LINK_PATH.test(pathname);
}

export function buildContentSecurityPolicy(
  options: Omit<SecurityHeaderOptions, "noReferrer">,
): string {
  const { nonce, apiOrigin, isDevelopment, isSecure } = options;

  const scriptSrc = ["'self'", `'nonce-${nonce}'`, "'strict-dynamic'"];
  if (isDevelopment) {
    scriptSrc.push("'unsafe-eval'");
  }

  const connectSrc = ["'self'", apiOrigin];
  if (isDevelopment) {
    connectSrc.push("ws:", "wss:");
  }

  const directives = [
    "default-src 'self'",
    `script-src ${scriptSrc.join(" ")}`,
    "style-src 'self' 'unsafe-inline'",
    "img-src 'self' blob: data:",
    "font-src 'self'",
    `connect-src ${connectSrc.join(" ")}`,
    "object-src 'none'",
    "base-uri 'self'",
    "form-action 'self'",
    "frame-ancestors 'none'",
    "manifest-src 'self'",
    "worker-src 'self'",
    "media-src 'self'",
  ];

  // La mise à niveau n'a de sens que sur une réponse HTTPS ; un build local en
  // HTTP casserait les appels vers une API locale en http.
  if (isSecure) {
    directives.push("upgrade-insecure-requests");
  }

  return directives.join("; ");
}

export function buildSecurityHeaders(
  options: SecurityHeaderOptions,
): Record<string, string> {
  const { isSecure, noReferrer = false } = options;

  const headers: Record<string, string> = {
    "Content-Security-Policy": buildContentSecurityPolicy(options),
    "X-Content-Type-Options": "nosniff",
    "X-Frame-Options": "DENY",
    "Referrer-Policy": noReferrer
      ? "no-referrer"
      : "strict-origin-when-cross-origin",
    "Permissions-Policy": PERMISSIONS_POLICY,
  };

  if (isSecure) {
    headers["Strict-Transport-Security"] = HSTS;
  }

  return headers;
}
