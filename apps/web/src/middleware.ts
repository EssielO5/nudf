import createMiddleware from "next-intl/middleware";
import { locales, defaultLocale } from "./i18n/request";

export default createMiddleware({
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

export const config = {
  matcher: ["/((?!api|_next|_vercel|.*\\..*).*)"],
};