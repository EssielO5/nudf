import { describe, expect, it } from "vitest";
import { firstQuery } from "@/lib/search-params";

describe("firstQuery", () => {
  it("renvoie la valeur simple telle quelle", () => {
    expect(firstQuery("42")).toBe("42");
  });

  it("renvoie la première valeur quand la clé est répétée", () => {
    expect(firstQuery(["42", "7"])).toBe("42");
  });

  it("renvoie undefined quand la clé est absente", () => {
    expect(firstQuery(undefined)).toBeUndefined();
  });

  it("renvoie undefined quand la liste est vide", () => {
    expect(firstQuery([])).toBeUndefined();
  });
});
