import { describe, expect, it } from "vitest";
import type { OpeningHours } from "@nudf/shared-types";
import {
  deliveryFeeCentimesFromInput,
  formatAddress,
  formatCount,
  formatDeliveryFeeInput,
  formatHour,
  formatTodayHours,
  formatVerificationDate,
} from "@/lib/format";

/** Dimanche 1er novembre 2026, 11 h à Cotonou (UTC+1, sans heure d'été). */
const SUNDAY_NOON = new Date("2026-11-01T10:00:00Z");
/** Samedi 31 octobre 23 h 30 UTC = dimanche 00 h 30 à Cotonou. */
const SUNDAY_EARLY = new Date("2026-10-31T23:30:00Z");
/** Samedi 31 octobre 23 h 30 UTC - une heure = samedi 23 h 30 à Cotonou. */
const SATURDAY_LATE = new Date("2026-10-31T22:30:00Z");

const SEED_HOURS: OpeningHours = {
  lundi: { open: "11:00", close: "23:00" },
  samedi: { open: "11:00", close: "23:00" },
  dimanche: { open: "12:00", close: "22:00" },
};

describe("formatAddress", () => {
  it("garde l'adresse seule quand elle contient déjà la ville", () => {
    expect(formatAddress("Rue 123, Cotonou", "Cotonou")).toBe(
      "Rue 123, Cotonou",
    );
  });

  it("ignore la casse du doublon", () => {
    expect(formatAddress("Rue 123, cotonou", "Cotonou")).toBe(
      "Rue 123, cotonou",
    );
  });

  it("ajoute la ville absente de l'adresse", () => {
    expect(formatAddress("Rue 12", "Cotonou")).toBe("Rue 12, Cotonou");
  });

  it("affiche la ville quand l'adresse manque", () => {
    expect(formatAddress(null, "Cotonou")).toBe("Cotonou");
  });

  it("affiche l'adresse quand la ville manque", () => {
    expect(formatAddress("Rue 12", null)).toBe("Rue 12");
  });

  it("renvoie une chaîne vide quand tout manque", () => {
    expect(formatAddress(null, null)).toBe("");
    expect(formatAddress("   ", "  ")).toBe("");
  });
});

describe("formatHour", () => {
  it("retire les minutes rondes", () => {
    expect(formatHour("11:00")).toBe("11h");
    expect(formatHour(" 23:00 ")).toBe("23h");
  });

  it("garde les minutes réelles", () => {
    expect(formatHour("11:30")).toBe("11h30");
    expect(formatHour("9:05")).toBe("9h05");
  });

  it("laisse intacte une valeur non reconnue", () => {
    expect(formatHour("midi")).toBe("midi");
  });
});

describe("formatTodayHours", () => {
  it("renvoie les horaires du jour ouvert", () => {
    expect(formatTodayHours(SEED_HOURS, SUNDAY_NOON)).toEqual({
      state: "open",
      open: "12:00",
      close: "22:00",
    });
  });

  it("suit la bascule de minuit à Cotonou, pas celle du serveur", () => {
    // 22 h 30 UTC : encore samedi à Cotonou ; 23 h 30 UTC : déjà dimanche.
    expect(formatTodayHours(SEED_HOURS, SATURDAY_LATE)).toEqual({
      state: "open",
      open: "11:00",
      close: "23:00",
    });
    expect(formatTodayHours(SEED_HOURS, SUNDAY_EARLY)).toEqual({
      state: "open",
      open: "12:00",
      close: "22:00",
    });
  });

  it("signale un jour sans ouverture", () => {
    const closed: OpeningHours = {
      ...SEED_HOURS,
      dimanche: { open: null, close: null },
    };

    expect(formatTodayHours(closed, SUNDAY_NOON)).toEqual({
      state: "closed",
    });
  });

  it("ne conclut rien sur une ligne horaire incomplète", () => {
    const incomplete: OpeningHours = {
      ...SEED_HOURS,
      dimanche: { open: "12:00", close: null },
    };

    expect(formatTodayHours(incomplete, SUNDAY_NOON)).toBeNull();
  });

  it("renvoie null quand les horaires sont absents", () => {
    expect(formatTodayHours(null, SUNDAY_NOON)).toBeNull();
  });

  it("renvoie null quand le jour courant n'est pas décrit", () => {
    const partial: OpeningHours = {
      lundi: { open: "11:00", close: "23:00" },
    };

    expect(formatTodayHours(partial, SUNDAY_NOON)).toBeNull();
  });
});

describe("formatCount", () => {
  it("garde zéro et sépare les milliers", () => {
    expect(formatCount(0)).toBe("0");
    expect(formatCount(1234)).toMatch(/^1[\s\u00a0\u202f]234$/);
  });
});

describe("formatVerificationDate", () => {
  it("affiche la date au jour près à Cotonou", () => {
    expect(formatVerificationDate("2026-10-29T15:22:12.000000Z")).toBe(
      "29 octobre 2026",
    );
  });

  it("ne rend rien pour une date illisible", () => {
    expect(formatVerificationDate("pas une date")).toBe("");
  });
});

describe("frais de livraison éditables", () => {
  it("préserve les centimes au aller-retour du formulaire", () => {
    expect(formatDeliveryFeeInput(750)).toBe("7.50");
    expect(deliveryFeeCentimesFromInput("7.50")).toBe(750);
    expect(formatDeliveryFeeInput(50000)).toBe("500.00");
    expect(deliveryFeeCentimesFromInput("500,00")).toBe(50000);
  });

  it("refuse une saisie non numérique", () => {
    expect(Number.isNaN(deliveryFeeCentimesFromInput("abc"))).toBe(true);
  });
});
