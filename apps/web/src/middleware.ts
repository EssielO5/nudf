import { NextResponse, type NextRequest } from "next/server";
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
 * Next normalise les barres obliques finales et répétées avant le middleware.
 * `next.config.mjs` désactive cette redirection automatique pour que la
 * réponse puisse porter les en-têtes, notamment `no-store` et `no-referrer`
 * du lien magique (revue #53).
 */
function normalizePathname(pathname: string): string {
  const collapsed = pathname.replace(/\/{2,}/g, "/");
  const trimmed = collapsed.replace(/\/+$/, "");

  return trimmed === "" ? "/" : trimmed;
}

/** Préfixe la locale par défaut d'un chemin qui n'en porte pas. */
function localizedPathname(pathname: string): string {
  const hasLocale = locales.some(
    (locale) =>
      pathname === `/${locale}` || pathname.startsWith(`/${locale}/`),
  );

  if (hasLocale) {
    return pathname;
  }

  return pathname === "/" ? `/${defaultLocale}` : `/${defaultLocale}${pathname}`;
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
  const normalizedPath = normalizePathname(pathname);
  const magicLink = isMagicLinkPath(normalizedPath, locales);
  const nonce = createNonce();
  const headers = buildSecurityHeaders({
    nonce,
    apiOrigin: API_ORIGIN,
    isDevelopment: process.env.NODE_ENV === "development",
    isProduction: process.env.NODE_ENV === "production",
    isSecure: isSecureRequest(request),
    // Le lien magique est un secret porteur : aucun referrer, quelle que soit
    // la destination (ADR-010, #34).
    noReferrer: magicLink,
  });

  // next-intl et le rendu lisent la nonce dans l'en-tête de requête. Le poser
  // avant les deux branches couvre aussi le rewrite de normalisation.
  request.headers.set(
    "Content-Security-Policy",
    headers["Content-Security-Policy"] ?? "",
  );

  // La normalisation est faite ici, car Next la ferait avant le middleware
  // (donc sans en-têtes). Un rewrite, et non un 3xx : le routeur Next réécrit
  // la destination d'une redirection de middleware sur un chemin à barre
  // oblique finale, ce qui boucle. Le chemin cible est localisé pour que la
  // route `[locale]` rende la page, le navigateur gardant son URL d'origine.
  if (normalizedPath !== pathname) {
    const target = new URL(request.url);
    target.pathname = localizedPathname(normalizedPath);

    const response = NextResponse.rewrite(target, {
      request: { headers: request.headers },
    });

    if (request.cookies.has("NEXT_LOCALE")) {
      response.cookies.delete("NEXT_LOCALE");
    }

    for (const [key, value] of Object.entries(headers)) {
      response.headers.set(key, value);
    }

    if (magicLink) {
      response.headers.set("Cache-Control", "no-store, max-age=0");
      response.headers.set("X-Robots-Tag", "noindex, nofollow");
    }

    return response;
  }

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
    // Reste des pages publiques, hors routes API et assets statiques. Les
    // extensions d'assets restent hors middleware (un `/fr/sw.js` casserait le
    // service worker), mais un chemin à extension non statique (`/wp-login.php`,
    // sonde classique) passe par la 404 applicative et reçoit les en-têtes.
    "/((?!api|_next|_vercel|.*\\.(?:png|jpe?g|gif|webp|avif|svg|ico|css|js|mjs|map|woff2?|ttf|otf|eot|txt|xml|webmanifest|md)).*)",
  ],
};