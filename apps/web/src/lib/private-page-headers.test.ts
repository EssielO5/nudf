import { describe, expect, it } from "vitest";
import {
  PRIVATE_PAGE_HEADERS,
  PRIVATE_PAGE_SOURCES,
  privatePageHeaderRules,
} from "../../private-page-headers.mjs";

/**
 * Contrat des en-têtes privés (#74) : les pages de compte, de commande et de
 * session ne doivent jamais être stockées ni indexées. Le test fige les
 * sources pour qu'une nouvelle page privée ne puisse pas être oubliée.
 */
describe("en-têtes des écrans privés", () => {
  it("couvre le compte, le checkout, les commandes et le back-office", () => {
    expect(PRIVATE_PAGE_SOURCES).toContain("/:locale(fr|en)/compte/:path*");
    expect(PRIVATE_PAGE_SOURCES).toContain(
      "/:locale(fr|en)/panier/commande",
    );
    expect(PRIVATE_PAGE_SOURCES).toContain(
      "/:locale(fr|en)/commandes/:path*",
    );
    expect(PRIVATE_PAGE_SOURCES).toContain(
      "/:locale(fr|en)/paiement/:path*",
    );
    expect(PRIVATE_PAGE_SOURCES).toContain("/:locale(fr|en)/admin/:path*");
    expect(PRIVATE_PAGE_SOURCES).toContain(
      "/:locale(fr|en)/restaurateur/:path*",
    );
    expect(PRIVATE_PAGE_SOURCES).toContain("/:locale(fr|en)/auth/:path*");
  });

  it("applique no-store et noindex à chaque source", () => {
    expect(privatePageHeaderRules).toHaveLength(PRIVATE_PAGE_SOURCES.length);

    for (const rule of privatePageHeaderRules) {
      expect(rule.headers).toEqual(PRIVATE_PAGE_HEADERS);
      expect(rule.headers).toContainEqual({
        key: "Cache-Control",
        value: "no-store, max-age=0",
      });
      expect(rule.headers).toContainEqual({
        key: "X-Robots-Tag",
        value: "noindex, nofollow",
      });
    }
  });
});
