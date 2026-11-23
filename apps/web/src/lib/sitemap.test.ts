import { describe, expect, it } from "vitest";
import { buildSitemapEntries } from "@/lib/sitemap";

/**
 * Sitemap public (#46, #52) : accueil, liste, pages légales et fiches
 * actives ; aucune URL privée, aucun paramètre.
 */

const BASE = "https://nudutin.test";

const LEGAL_URLS = [
  `${BASE}/fr/legal/mentions-legales`,
  `${BASE}/fr/legal/confidentialite`,
  `${BASE}/fr/legal/cookies`,
  `${BASE}/fr/legal/conditions-utilisation`,
];

describe("buildSitemapEntries", () => {
  it("liste l'accueil, la liste, les pages légales et les fiches actives", () => {
    const entries = buildSitemapEntries(
      "fr",
      [
        {
          slug: "le-palais-beninois",
          menu_updated_at: "2026-11-20T10:00:00.000000Z",
        },
        { slug: "pasta-paradise", menu_updated_at: null },
      ],
      BASE,
    );

    expect(entries.map((entry) => entry.url)).toEqual([
      `${BASE}/fr`,
      `${BASE}/fr/restaurants`,
      ...LEGAL_URLS,
      `${BASE}/fr/restaurants/le-palais-beninois`,
      `${BASE}/fr/restaurants/pasta-paradise`,
    ]);
    expect(entries[6]?.lastModified).toEqual(
      new Date("2026-11-20T10:00:00.000000Z"),
    );
    expect(entries[7]?.lastModified).toBeUndefined();

    // Les pages légales sont indexables et datées de leur révision.
    for (const entry of entries.slice(2, 6)) {
      expect(entry.lastModified).toEqual(
        new Date("2026-11-23T00:00:00.000Z"),
      );
      expect(entry.changeFrequency).toBe("monthly");
    }
  });

  it("n'inclut ni lien magique, ni admin, ni fresh, ni paramètre", () => {
    const entries = buildSitemapEntries(
      "fr",
      [{ slug: "le-palais-beninois", menu_updated_at: null }],
      BASE,
    );
    const urls = entries.map((entry) => entry.url).join("\n");

    expect(urls).not.toContain("/r/");
    expect(urls).not.toContain("signature");
    expect(urls).not.toContain("/admin");
    expect(urls).not.toContain("fresh=1");
    expect(urls).not.toContain("?");
  });

  it("écarte les slugs invalides et les doublons", () => {
    const entries = buildSitemapEntries(
      "fr",
      [
        { slug: "pasta-paradise", menu_updated_at: null },
        { slug: "pasta-paradise", menu_updated_at: null },
        { slug: "../r/magic", menu_updated_at: null },
        { slug: "signature=abc", menu_updated_at: null },
        { slug: "", menu_updated_at: null },
      ],
      BASE,
    );

    expect(entries).toHaveLength(7);
    expect(entries[6]?.url).toBe(`${BASE}/fr/restaurants/pasta-paradise`);
  });
});
