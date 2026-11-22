import type { MetadataRoute } from "next";
import { absoluteUrl, siteUrlFromEnv } from "@/lib/seo";

/**
 * `/robots.txt` (#46) : les pages publiques sont ouvertes ; l'admin et l'API
 * restent hors indexation.
 *
 * Le lien magique `/fr/r/...` n'est volontairement pas `Disallow` : Google
 * doit pouvoir crawler la page pour lire son `noindex` (ADR-014, décision
 * propriétaire 2026-11-22). Elle reste `noindex`, `nofollow`, `no-referrer`
 * et `no-store` par en-tête et métadonnée.
 */
export default function robots(): MetadataRoute.Robots {
  return {
    rules: [
      {
        userAgent: "*",
        allow: "/",
        disallow: ["/admin", "/*/admin", "/api"],
      },
    ],
    sitemap: absoluteUrl("/sitemap.xml"),
    host: siteUrlFromEnv(),
  };
}
