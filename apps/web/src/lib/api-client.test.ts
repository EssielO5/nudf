import { describe, expect, it } from "vitest";
import { ApiClientError, isValidationErrorFor } from "./api-client";

function validationError(details: unknown): ApiClientError {
  return new ApiClientError(
    422,
    "VALIDATION_FAILED",
    "Données invalides.",
    details,
  );
}

describe("isValidationErrorFor", () => {
  it("reconnaît le champ d'une erreur de validation", () => {
    expect(
      isValidationErrorFor(validationError({ page: ["Trop grand."] }), "page"),
    ).toBe(true);
  });

  it("refuse un autre champ", () => {
    expect(
      isValidationErrorFor(validationError({ page: ["Trop grand."] }), "city"),
    ).toBe(false);
  });

  it("refuse une erreur qui n'est pas une validation", () => {
    expect(
      isValidationErrorFor(
        new ApiClientError(500, "HTTP_ERROR", "Erreur", null),
        "page",
      ),
    ).toBe(false);
  });

  it("refuse des détails absents ou non objets", () => {
    expect(isValidationErrorFor(validationError(null), "page")).toBe(false);
    expect(isValidationErrorFor(validationError("page"), "page")).toBe(false);
    expect(isValidationErrorFor(new Error("boom"), "page")).toBe(false);
  });
});
