import { type NextRequest, type NextResponse } from "next/server";
import createMiddleware from "next-intl/middleware";
import { locales, defaultLocale } from "./i18n/request";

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

export default function middleware(request: NextRequest): NextResponse {
  const response = intlMiddleware(request);

  // `localeCookie: false` empêche un nouveau dépôt mais ne supprime pas un
  // cookie hérité d'une version précédente. On le retire pour que l'audit
  // « aucun cookie » soit vrai aussi pour les visiteurs existants (#52).
  if (request.cookies.has("NEXT_LOCALE")) {
    response.cookies.delete("NEXT_LOCALE");
  }

  return response;
}

export const config = {
  matcher: ["/((?!api|_next|_vercel|.*\\..*).*)"],
};