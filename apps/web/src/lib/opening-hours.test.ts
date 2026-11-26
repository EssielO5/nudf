import { describe, expect, it } from "vitest";
import {
  DEFAULT_CLOSE,
  DEFAULT_OPEN,
  WEEK_DAYS,
  editableHoursFrom,
  openingHoursPayload,
} from "./opening-hours";

/**
 * Conversion des horaires stockés vers l'état éditable du formulaire
 * (ticket #61). L'API reste seule juge de la validité ; ce module garantit
 * qu'aucune heure déjà saisie n'est perdue quand une journée est fermée.
 */

describe("horaires éditables", () => {
  it("liste les sept jours dans l'ordre français", () => {
    expect(WEEK_DAYS).toEqual([
      "lundi",
      "mardi",
      "mercredi",
      "jeudi",
      "vendredi",
      "samedi",
      "dimanche",
    ]);
  });

  it("préremplit un jour ouvert depuis la fiche", () => {
    const hours = editableHoursFrom({
      lundi: { open: "11:30", close: "23:00" },
    });

    expect(hours.lundi).toEqual({
      closed: false,
      open: "11:30",
      close: "23:00",
    });
  });

  it("préremplit un jour absent comme fermé avec des heures de reprise", () => {
    const hours = editableHoursFrom({});

    expect(hours.mardi).toEqual({
      closed: true,
      open: DEFAULT_OPEN,
      close: DEFAULT_CLOSE,
    });
  });

  it("considère une journée sans bornes comme fermée", () => {
    const hours = editableHoursFrom({
      dimanche: { open: null, close: null },
    });

    expect(hours.dimanche.closed).toBe(true);
  });

  it("écrit une journée fermée avec deux bornes nulles", () => {
    const hours = editableHoursFrom({
      lundi: { open: "11:00", close: "23:00" },
    });
    hours.lundi.closed = true;

    expect(openingHoursPayload(hours).lundi).toEqual({
      open: null,
      close: null,
    });
  });

  it("conserve les heures d'une journée fermée pour la rouvrir sans perte", () => {
    const hours = editableHoursFrom({
      lundi: { open: "11:30", close: "23:15" },
    });
    hours.lundi.closed = true;
    hours.lundi.closed = false;

    expect(openingHoursPayload(hours).lundi).toEqual({
      open: "11:30",
      close: "23:15",
    });
  });

  it("produit toujours les sept jours attendus par l'API", () => {
    const payload = openingHoursPayload(editableHoursFrom(null));

    expect(Object.keys(payload)).toEqual([...WEEK_DAYS]);
  });
});
