import { describe, expect, it } from "vitest";
import {
  AuthMeResponseSchema,
  AuthSessionResponseSchema,
} from "@nudf/shared-types";
import { ApiClientError } from "./api-error";
import { authErrorMessage, fieldErrors } from "./auth-client";

const user = {
  id: 12,
  name: "Awa Sossou",
  email: "awa@example.test",
  phone: "+2290112345678",
  role: "restaurant",
  locale: "fr",
  email_verified: false,
  email_verified_at: null,
  created_at: "2026-11-25T10:00:00+00:00",
};

describe("contrat d'authentification (#59)", () => {
  it("accepte le profil renvoyé par l'API", () => {
    const parsed = AuthMeResponseSchema.safeParse({ user });

    expect(parsed.success).toBe(true);
  });

  it("accepte une réponse de session sans token (session web)", () => {
    const parsed = AuthSessionResponseSchema.safeParse({ user });

    expect(parsed.success).toBe(true);
  });

  it("refuse un rôle inconnu", () => {
    const parsed = AuthSessionResponseSchema.safeParse({
      user: { ...user, role: "super-admin" },
    });

    expect(parsed.success).toBe(false);
  });

  it("refuse un profil sans état de vérification", () => {
    const parsed = AuthMeResponseSchema.safeParse({
      user: { ...user, email_verified: undefined },
    });

    expect(parsed.success).toBe(false);
  });

  it("accepte un compte client sans email avec sa locale", () => {
    const parsed = AuthMeResponseSchema.safeParse({
      user: {
        ...user,
        email: null,
        phone: "+2290112345678",
        role: "client",
        locale: "en",
      },
    });

    expect(parsed.success).toBe(true);
  });
});

describe("erreurs d'authentification (#59)", () => {
  it("extrait les erreurs par champ d'un 422", () => {
    const error = new ApiClientError(422, "VALIDATION_FAILED", "Invalide.", {
      email: ["Adresse déjà utilisée."],
      phone: ["Numéro invalide."],
      details: "pas un tableau",
    });

    expect(fieldErrors(error)).toEqual({
      email: ["Adresse déjà utilisée."],
      phone: ["Numéro invalide."],
    });
  });

  it("ignore les erreurs qui ne sont pas de validation", () => {
    expect(
      fieldErrors(new ApiClientError(401, "AUTH_INVALID_CREDENTIALS", "Non.", [])),
    ).toEqual({});
    expect(fieldErrors(new Error("boom"))).toEqual({});
  });

  it("traduit un 429 en message d'attente", () => {
    expect(
      authErrorMessage(
        new ApiClientError(429, "RATE_LIMITED", "Trop de requêtes.", []),
        "Repli",
      ),
    ).toContain("Réessayez dans une minute");
  });

  it("traduit une session expirée", () => {
    expect(
      authErrorMessage(
        new ApiClientError(419, "HTTP_ERROR", "CSRF token mismatch.", []),
        "Repli",
      ),
    ).toContain("Session expirée");
  });

  it("garde le message API pour les autres erreurs", () => {
    expect(
      authErrorMessage(
        new ApiClientError(
          401,
          "AUTH_INVALID_CREDENTIALS",
          "Identifiants incorrects.",
          [],
        ),
        "Repli",
      ),
    ).toBe("Identifiants incorrects.");
  });
});
