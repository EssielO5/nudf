import type { Metadata, Viewport } from "next";
import { Bricolage_Grotesque, Source_Sans_3 } from "next/font/google";
import { NextIntlClientProvider } from "next-intl";
import { getMessages, getTranslations, setRequestLocale } from "next-intl/server";
import { notFound } from "next/navigation";
import "@/app/globals.css";
import { Providers } from "@/components/providers";
import { SiteFooter } from "@/components/site-footer";
import { SiteHeader } from "@/components/site-header";
import { locales, type Locale } from "@/i18n/request";
import { siteUrlFromEnv } from "@/lib/seo";

const display = Bricolage_Grotesque({
  subsets: ["latin"],
  variable: "--font-display",
  display: "optional",
  preload: true,
  weight: "variable",
});

const body = Source_Sans_3({
  subsets: ["latin"],
  variable: "--font-body",
  display: "optional",
  preload: true,
  weight: "variable",
});

/**
 * Toutes les pages publiques sont rendues à la demande : la fraîcheur des
 * menus l'exige, et la CSP nonce de #53 interdit de resservir un HTML dont les
 * scripts inline porteraient une nonce périmée. Cela couvre aussi les bornes
 * 404, prérendues sinon hors du nonce de la requête.
 */
export const dynamic = "force-dynamic";

interface LocaleLayoutProps {
  children: React.ReactNode;
  params: Promise<{ locale: string }>;
}

export function generateStaticParams(): Array<{ locale: Locale }> {
  return locales.map((locale) => ({ locale }));
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: Locale }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "Home" });
  return {
    metadataBase: new URL(siteUrlFromEnv()),
    title: t("title"),
    description: t("subtitle"),
  };
}

export const viewport: Viewport = {
  themeColor: [
    { media: "(prefers-color-scheme: light)", color: "#f4e9d8" },
    { media: "(prefers-color-scheme: dark)", color: "#0e4d3a" },
  ],
  width: "device-width",
  initialScale: 1,
};

export default async function LocaleLayout({
  children,
  params,
}: LocaleLayoutProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  if (!locales.includes(locale as Locale)) notFound();

  // Requis par next-intl pour le rendu statique (cf. generateStaticParams) :
  // sans lui, `getMessages()`/`useTranslations()` forcent du dynamique et
  // le prerender du build échoue. Source : next-intl « static rendering ».
  setRequestLocale(locale);

  const messages = await getMessages();

  return (
    <html lang={locale} className={`${display.variable} ${body.variable}`}>
      <body className="font-sans">
        <NextIntlClientProvider locale={locale} messages={messages}>
          <Providers>
            <SiteHeader locale={locale} />
            {children}
            <SiteFooter />
          </Providers>
        </NextIntlClientProvider>
      </body>
    </html>
  );
}