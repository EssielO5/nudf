import { getRequestConfig } from "next-intl/server";
import { notFound } from "next/navigation";

export const locales = ["fr", "en"] as const;
export type Locale = (typeof locales)[number];
export const defaultLocale: Locale = "fr";

export default getRequestConfig(async ({ requestLocale }) => {
  // next-intl ≥ 3.22 : `locale` (synchrone, via headers) est déprécié.
  // `requestLocale` lit la locale posée par `setRequestLocale()` dans le layout,
  // sans toucher aux headers → le prerender statique reste possible.
  // La locale DOIT être retournée explicitement (erreur en next-intl v4 sinon).
  const locale = await requestLocale;
  if (!locale || !locales.includes(locale as Locale)) notFound();
  return {
    locale,
    messages: (await import(`../../messages/${locale}.json`)).default,
  };
});