import { type NextRequest, type NextResponse } from "next/server";
import createMiddleware from "next-intl/middleware";
import { locales, defaultLocale } from "./i18n/request";
import { API_ORIGIN } from "./lib/api-url";
import {
  buildSecurityHeaders,
  isMagicLinkPath,
} from "./lib/security-headers";

const intlMiddleware = createMiddleware({
  locales,
  defaultLocale,
  localePrefix: "always",
  // UI 100 % francophone en v1 (lot 1-Web) : pas de détection de langue,
  // `/` redirige toujours vers `/fr`. L'infra `en` reste en place (différé).
  localeDetection: false,
  // La locale est toujours dans le chemin : aucun cookie `NEXT_LOCALE` n'est
  // nécessaire. Sans cette option, next-intl en dépose un quand la langue du
  // navigateur diffère de la locale de l'URL (#52, audit cookies).
  localeCookie: false,
});

/**
 * Nonce par requête, au format attendu par Next (base64 sans espace).
 * Next lit le nonce dans l'en-tête de requête `Content-Security-Policy` et le
 * pose sur ses scripts inline.
 */
function createNonce(): string {
  return btoa(crypto.randomUUID());
}

/**
 * HSTS et `upgrade-insecure-requests` n'ont de sens qu'en HTTPS. Le protocole
 * vient du reverse proxy en production (`x-forwarded-proto`) ; en local, la
 * requête reste en HTTP et aucun en-tête contraignant n'est envoyé.
 */
function isSecureRequest(request: NextRequest): boolean {
  const forwarded = request.headers
    .get("x-forwarded-proto")
    ?.split(",")[0]
    ?.trim()
    .toLowerCase();

  return forwarded === "https" || request.nextUrl.protocol === "https:";
}

export default function middleware(request: NextRequest): NextResponse {
  const pathname = request.nextUrl.pathname;
  const nonce = createNonce();
  const headers = buildSecurityHeaders({
    nonce,
    apiOrigin: API_ORIGIN,
    isDevelopment: process.env.NODE_ENV === "development",
    isProduction: process.env.NODE_ENV === "production",
    isSecure: isSecureRequest(request),
    // Le lien magique est un secret porteur : aucun referrer, quelle que soit
    // la destination (ADR-010, #34).
    noReferrer: isMagicLinkPath(pathname, locales),
  });

  // next-intl recopie les en-têtes reçus dans la réponse interne qu'il rend
  // (`NextResponse.next/rewrite`). Poser la CSP sur la requête la transmet au
  // rendu Next, qui applique le nonce aux scripts.
  request.headers.set(
    "Content-Security-Policy",
    headers["Content-Security-Policy"] ?? "",
  );

  const response = intlMiddleware(request);

  // `localeCookie: false` empêche un nouveau dépôt mais ne supprime pas un
  // cookie hérité d'une version précédente. On le retire pour que l'audit
  // « aucun cookie » soit vrai aussi pour les visiteurs existants (#52).
  if (request.cookies.has("NEXT_LOCALE")) {
    response.cookies.delete("NEXT_LOCALE");
  }

  for (const [key, value] of Object.entries(headers)) {
    response.headers.set(key, value);
  }

  return response;
}

export const config = {
  matcher: [
    // Toute page localisée, y compris un segment à extension (`/fr/foo.php`) :
    // la route attrape-tout rend alors une 404 HTML qui doit porter les
    // en-têtes de sécurité.
    "/(fr|en)/:path*",
    // Reste des pages publiques, hors routes API et fichiers statiques. Les
    // assets racine (`/images/...`, `/sw.js`, `/_next/...`) restent hors
    // middleware : ils ne rendent pas de document.
    "/((?!api|_next|_vercel|.*\\..*).*)",
  ],
};