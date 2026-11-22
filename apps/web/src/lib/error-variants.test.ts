import { describe, expect, it } from "vitest";
import { ERROR_VARIANTS, pickErrorVariant } from "./error-variants";

describe("pickErrorVariant", () => {
  it("reste stable pour une même graine", () => {
    const first = pickErrorVariant("page-10001");

    expect(pickErrorVariant("page-10001")).toBe(first);
  });

  it("retourne toujours une variante connue", () => {
    for (const seed of ["", "a", "erreur 422", "x".repeat(1000)]) {
      expect(ERROR_VARIANTS).toContain(pickErrorVariant(seed));
    }
  });

  it("sans graine, retombe sur la première variante", () => {
    expect(pickErrorVariant(undefined)).toBe(ERROR_VARIANTS[0]);
  });
});
