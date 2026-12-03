import { describe, expect, it } from "vitest";
import { parseDemoMode } from "@/lib/public-config";

describe("parseDemoMode (ADR-035)", () => {
  it("active le bandeau uniquement sur un drapeau explicite", () => {
    expect(parseDemoMode({ payment: { demo_mode: true } })).toBe(true);
    expect(parseDemoMode({ payment: { demo_mode: false } })).toBe(false);
  });

  it("considère le mode démo inactif hors contrat", () => {
    expect(parseDemoMode(null)).toBe(false);
    expect(parseDemoMode({})).toBe(false);
    expect(parseDemoMode({ payment: {} })).toBe(false);
    expect(parseDemoMode({ payment: { demo_mode: "true" } })).toBe(false);
  });

  it("refuse toute clé inattendue, par exemple un nom de prestataire", () => {
    expect(
      parseDemoMode({ payment: { demo_mode: true, provider: "demo" } }),
    ).toBe(false);
    expect(
      parseDemoMode({ payment: { demo_mode: true }, secret: "x" }),
    ).toBe(false);
  });
});
