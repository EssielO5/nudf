import { describe, expect, it } from "vitest";
import en from "../../messages/en.json";
import fr from "../../messages/fr.json";

type Dict = Record<string, unknown>;

/** Clés feuilles en pointillé : ["Nav.home", "Home.fresh_counter", ...]. */
function leafKeys(node: unknown, prefix = ""): string[] {
  if (typeof node === "string" || node === null) {
    return [prefix];
  }
  if (typeof node !== "object") {
    return [];
  }
  return Object.entries(node as Dict).flatMap(([key, value]) =>
    leafKeys(value, prefix === "" ? key : `${prefix}.${key}`),
  );
}

function getPath(root: Dict, path: string): unknown {
  let current: unknown = root;
  for (const part of path.split(".")) {
    if (typeof current !== "object" || current === null) {
      return undefined;
    }
    current = (current as Dict)[part];
  }
  return current;
}

describe("parité i18n fr/en (ticket #37)", () => {
  it("chaque clé fr existe en en", () => {
    const missing = leafKeys(fr).filter(
      (key) => getPath(en as Dict, key) === undefined,
    );

    expect(missing).toEqual([]);
  });

  it("chaque clé en existe en fr", () => {
    const extra = leafKeys(en).filter(
      (key) => getPath(fr as Dict, key) === undefined,
    );

    expect(extra).toEqual([]);
  });
});
