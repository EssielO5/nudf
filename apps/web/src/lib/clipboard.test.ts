import { describe, expect, it } from "vitest";
import { copyText } from "@/lib/clipboard";

/**
 * Copie de la référence (ticket #76).
 *
 * Le rendu serveur et les tests unitaires n'ont pas de DOM : la copie doit
 * répondre `false` sans lever, jamais tenter d'accéder à `document`.
 */
describe("copyText", () => {
  it("refuse proprement sans DOM", () => {
    expect(copyText("NUD-20261127-ABCDEFGHIJ")).toBe(false);
  });
});
