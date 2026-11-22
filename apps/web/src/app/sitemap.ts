import type { MetadataRoute } from "next";
import { defaultLocale } from "@/i18n/request";
import { getSitemapRestaurants } from "@/lib/restaurants";
import { buildSitemapEntries } from "@/lib/sitemap";

/**
 * `/sitemap.xml` (#46) : accueil, liste non filtrée et fiches actives.
 * Jamais de lien magique `/r/`, de route admin ni de `?fresh=1`.
 *
 * Rendu à la demande : un build sans API ne doit jamais figer ni échouer.
 */
export const dynamic = "force-dynamic";

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const restaurants = await getSitemapRestaurants().catch(
    (error: unknown) => {
      // Sans API, le sitemap reste valide pour l'accueil et la liste ; le
      // journal garde la cause visible plutôt que d'inventer des fiches.
      console.error("Sitemap : restaurants indisponibles", error);
      return [];
    },
  );

  return buildSitemapEntries(defaultLocale, restaurants);
}
