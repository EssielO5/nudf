import createMiddleware from "next-intl/middleware";
import { locales, defaultLocale } from "./i18n/request";

export default createMiddleware({
  locales,
  defaultLocale,
  localePrefix: "always",
  // UI 100 % francophone en v1 (lot 1-Web) : pas de détection de langue,
  // `/` redirige toujours vers `/fr`. L'infra `en` reste en place (différé).
  localeDetection: false,
});

export const config = {
  matcher: ["/((?!api|_next|_vercel|.*\\..*).*)"],
};