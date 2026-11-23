import type { Locale } from "@/i18n/request";
import {
  LEGAL_DOCUMENTS,
  LEGAL_REVISION_DATE,
  type LegalDocument,
  type LegalSlug,
} from "@/lib/legal-content";
import { absoluteUrl, siteUrlFromEnv } from "@/lib/seo";

export { LEGAL_REVISION_DATE, legalSlugs } from "@/lib/legal-content";
export type {
  LegalBlock,
  LegalDocument,
  LegalSection,
  LegalSlug,
} from "@/lib/legal-content";

/**
 * Pages légales publiques (#52) : URL, canonical, sitemap et date de révision.
 * Le contenu éditorial vit dans `legal-content.ts`. Les textes sont français
 * uniquement en v1 ; les routes des autres locales renvoient 404.
 */

export const LEGAL_LOCALE: Locale = "fr";

/** Document légal, ou `null` si le slug est inconnu. */
export function getLegalDocument(slug: string): LegalDocument | null {
  if (!Object.hasOwn(LEGAL_DOCUMENTS, slug)) {
    return null;
  }
  return LEGAL_DOCUMENTS[slug as LegalSlug];
}

/** Chemin public d'une page légale, toujours en français. */
export function legalPagePath(slug: LegalSlug): string {
  return `/${LEGAL_LOCALE}/legal/${slug}`;
}

/** URL absolue d'une page légale, pour le canonical et le sitemap. */
export function legalPageUrl(
  slug: LegalSlug,
  base: string = siteUrlFromEnv(),
): string {
  return absoluteUrl(legalPagePath(slug), base);
}

/** Date de révision lisible dans la langue de la page. */
export function formatLegalDate(locale: Locale): string {
  return new Intl.DateTimeFormat(locale === "en" ? "en-GB" : "fr-FR", {
    day: "numeric",
    month: "long",
    year: "numeric",
    timeZone: "UTC",
  }).format(new Date(`${LEGAL_REVISION_DATE}T00:00:00.000Z`));
}
