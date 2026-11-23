import {
  LEGAL_REVISION_DATE,
  legalPageUrl,
  legalSlugs,
} from "@/lib/legal";
import {
  absoluteUrl,
  restaurantDetailUrl,
  restaurantListUrl,
  siteUrlFromEnv,
} from "@/lib/seo";

/**
 * Sitemap public (#46, #52) : accueil, liste, pages légales et fiches actives.
 * Aucun lien magique, aucune route admin, aucun `?fresh=1`.
 */

export interface SitemapRestaurant {
  slug: string;
  menu_updated_at: string | null;
}

export interface SitemapEntry {
  url: string;
  lastModified?: Date;
  changeFrequency?: "daily" | "weekly" | "monthly";
  priority?: number;
}

const SITEMAP_SLUG = /^[A-Za-z0-9-]+$/;

function lastModified(value: string | null): Date | undefined {
  if (value === null) {
    return undefined;
  }
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? undefined : date;
}

export function buildSitemapEntries(
  locale: string,
  restaurants: readonly SitemapRestaurant[],
  base: string = siteUrlFromEnv(),
): SitemapEntry[] {
  const entries: SitemapEntry[] = [
    {
      url: absoluteUrl(`/${locale}`, base),
      changeFrequency: "daily",
      priority: 1,
    },
    {
      url: restaurantListUrl({ locale, params: {}, page: 1 }, base),
      changeFrequency: "daily",
      priority: 0.9,
    },
  ];

  const legalLastModified = new Date(
    `${LEGAL_REVISION_DATE}T00:00:00.000Z`,
  );
  for (const slug of legalSlugs) {
    entries.push({
      url: legalPageUrl(slug, base),
      lastModified: legalLastModified,
      changeFrequency: "monthly",
      priority: 0.3,
    });
  }

  const seen = new Set<string>();
  for (const restaurant of restaurants) {
    if (
      !SITEMAP_SLUG.test(restaurant.slug) ||
      seen.has(restaurant.slug)
    ) {
      continue;
    }
    seen.add(restaurant.slug);

    entries.push({
      url: restaurantDetailUrl(locale, restaurant.slug, base),
      lastModified: lastModified(restaurant.menu_updated_at),
      changeFrequency: "weekly",
      priority: 0.7,
    });
  }

  return entries;
}
