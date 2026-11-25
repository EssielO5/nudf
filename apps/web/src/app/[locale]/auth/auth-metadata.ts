import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";

/**
 * Métadonnées communes des écrans d'authentification (ticket #59).
 *
 * Ces pages manipulent des sessions et des jetons : jamais indexées, jamais
 * mises en cache, et aucun referrer vers l'extérieur.
 */
export async function authMetadata(
  locale: string,
  titleKey: string,
): Promise<Metadata> {
  const t = await getTranslations({ locale, namespace: "Auth" });

  return {
    title: `${t(titleKey)} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}
