import { describe, expect, it } from "vitest";
import {
  isFreshFilter,
  readRestaurantListState,
} from "@/lib/list-state";

/**
 * État de la liste (#46) : params stables, taille de page API et détection
 * du filtre `fresh` qui passe la page en noindex.
 */

describe("readRestaurantListState", () => {
  it("applique la taille de page web et ne rejoue que les params connus", () => {
    const state = readRestaurantListState({
      per_page: "999",
      cuisine_type: ["Béninoise", "Italienne"],
      fresh: "1",
      utm_source: "newsletter",
    });

    expect(state.params).toEqual({
      cuisine_type: "Béninoise",
      fresh: "1",
      per_page: "24",
    });
    expect(state.apiQuery).toBe(
      "?cuisine_type=B%C3%A9ninoise&fresh=1&per_page=24",
    );
  });

  it("envoie toujours la taille de page effective à l'API", () => {
    const state = readRestaurantListState({});

    expect(state.params).toEqual({});
    expect(state.apiQuery).toBe("?per_page=12");
  });

  it("transmet une page valide et ignore une page invalide", () => {
    expect(readRestaurantListState({ page: "2" }).apiQuery).toBe(
      "?page=2&per_page=12",
    );
    expect(readRestaurantListState({ page: "abc" }).apiQuery).toBe(
      "?per_page=12",
    );
    expect(readRestaurantListState({ page: "0" }).apiQuery).toBe(
      "?per_page=12",
    );
  });
});

describe("isFreshFilter", () => {
  it("reconnaît les valeurs vraies acceptées par l'API", () => {
    for (const value of ["1", "true", "TRUE", "on", "yes"]) {
      expect(isFreshFilter(value)).toBe(true);
    }
  });

  it("ignore les valeurs fausses ou absentes", () => {
    for (const value of [undefined, "", "0", "false", "non"]) {
      expect(isFreshFilter(value)).toBe(false);
    }
  });
});
