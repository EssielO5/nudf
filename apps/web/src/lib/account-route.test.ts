import { describe, expect, it } from "vitest";
import type { AuthUser } from "@nudf/shared-types";
import { homePathFor } from "./account-route";

const base: AuthUser = {
  id: 1,
  name: "Awa",
  email: "awa@example.test",
  phone: "+2290112345678",
  role: "client",
  locale: "fr",
  email_verified: false,
  email_verified_at: null,
  created_at: null,
};

describe("destination après connexion (ticket #74)", () => {
  it("envoie un client sur son compte", () => {
    expect(homePathFor(base, "fr")).toBe("/fr/compte");
  });

  it("envoie un restaurateur vérifié sur son espace", () => {
    expect(
      homePathFor({ ...base, role: "restaurant", email_verified: true }, "en"),
    ).toBe("/en/restaurateur");
  });

  it("envoie un restaurateur non vérifié vers la vérification", () => {
    expect(homePathFor({ ...base, role: "restaurant" }, "fr")).toBe(
      "/fr/auth/verify-email?status=pending",
    );
  });

  it("envoie un admin sur son espace historique", () => {
    expect(homePathFor({ ...base, role: "admin" }, "fr")).toBe(
      "/fr/restaurateur",
    );
  });
});
