import type { MetadataRoute } from "next";
import { absoluteUrl, siteUrlFromEnv } from "@/lib/seo";

/**
 * `/robots.txt` (#46) : les pages publiques sont ouvertes ; le lien magique
 * (`/fr/r/...`), l'admin et l'API restent hors indexation.
 */
export default function robots(): MetadataRoute.Robots {
  return {
    rules: [
      {
        userAgent: "*",
        allow: "/",
        disallow: ["/r/", "/*/r/", "/admin", "/*/admin", "/api"],
      },
    ],
    sitemap: absoluteUrl("/sitemap.xml"),
    host: siteUrlFromEnv(),
  };
}
