import { describe, expect, it } from "vitest";
import {
  LEGAL_REVISION_DATE,
  formatLegalDate,
  getLegalDocument,
  legalPageUrl,
  legalSlugs,
} from "@/lib/legal";
import { LEGAL_DOCUMENTS } from "@/lib/legal-content";

/**
 * Pages légales (#52) : quatre documents publics français, avec des champs
 * explicitement à compléter. Aucune donnée d'entité n'est inventée.
 */

const BASE = "https://nudutin.test";

/** Libellés de champs attendus, par document. */
const REQUIRED_FIELDS: Record<(typeof legalSlugs)[number], string[]> = {
  "mentions-legales": [
    "raison sociale",
    "RCCM",
    "IFU",
    "siège social",
    "responsable de la publication",
    "hébergeur",
    "contact",
  ],
  confidentialite: [
    "responsable du traitement",
    "bases légales",
    "durée de conservation",
    "exercer vos droits",
    "APDP",
  ],
  cookies: ["contact"],
  "conditions-utilisation": ["contact", "juridiction"],
};

function fieldLabels(slug: (typeof legalSlugs)[number]): string[] {
  const document = getLegalDocument(slug);
  if (document === null) {
    return [];
  }
  return document.sections.flatMap((section) =>
    section.blocks
      .filter((block) => block.kind === "field")
      .map((block) => block.label),
  );
}

describe("getLegalDocument", () => {
  it("fournit les quatre documents légaux français", () => {
    for (const slug of legalSlugs) {
      const document = getLegalDocument(slug);

      expect(document, slug).not.toBeNull();
      expect(document?.slug).toBe(slug);
      expect(document?.title.trim()).not.toBe("");
      expect(document?.description.trim()).not.toBe("");
      expect(document?.intro.length).toBeGreaterThan(0);
      expect(document?.sections.length).toBeGreaterThan(0);
    }
  });

  it("marque les champs inconnus à compléter, document par document", () => {
    for (const slug of legalSlugs) {
      const labels = fieldLabels(slug)
        .join(" | ")
        .toLocaleLowerCase("fr");

      expect(labels, slug).not.toBe("");
      for (const required of REQUIRED_FIELDS[slug]) {
        expect(labels, `${slug} : ${required}`).toContain(
          required.toLocaleLowerCase("fr"),
        );
      }
    }
  });

  it("publie les durées de conservation connues et l'absence de session publique", () => {
    const text = JSON.stringify(LEGAL_DOCUMENTS).toLocaleLowerCase("fr");

    expect(text).toContain("90 jours");
    expect(text).toContain("12 mois");
    expect(text).toContain("48 heures");
    expect(text).toContain("2 heures");
    expect(text).toContain("les routes publiques de l'api sont sans session");
  });

  it("n'invente aucune coordonnée, adresse web ni numéro réel", () => {
    for (const slug of legalSlugs) {
      const document = getLegalDocument(slug);
      expect(document, slug).not.toBeNull();

      const text = JSON.stringify(document);
      expect(text, slug).not.toMatch(/@/);
      expect(text, slug).not.toMatch(/https?:\/\//);

      for (const label of fieldLabels(slug)) {
        expect(label, `${slug} : ${label}`).not.toMatch(
          /\+?\d[\d\s.-]{6,}/,
        );
      }
    }
  });

  it("ne renvoie rien pour un slug inconnu ou hérité du prototype", () => {
    for (const slug of [
      "",
      "admin",
      "../r/signature",
      "constructor",
      "__proto__",
      "toString",
    ]) {
      expect(getLegalDocument(slug), slug).toBeNull();
    }
  });
});

describe("legalPageUrl", () => {
  it("construit une URL publique absolue en français, sans paramètre", () => {
    for (const slug of legalSlugs) {
      const url = new URL(legalPageUrl(slug, BASE));

      expect(url.origin).toBe(BASE);
      expect(url.pathname).toBe(`/fr/legal/${slug}`);
      expect(url.search).toBe("");
    }
  });
});

describe("formatLegalDate", () => {
  it("date la révision dans la langue demandée", () => {
    expect(LEGAL_REVISION_DATE).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(formatLegalDate("fr")).toBe("23 novembre 2026");
    expect(formatLegalDate("en")).toBe("23 November 2026");
  });
});
