import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { describe, expect, it } from "vitest";
import { ALLERGEN_CODES } from "@nudf/shared-types";

/**
 * Parité des codes d'allergènes entre l'API et le contrat partagé (#69).
 *
 * Les codes vivent dans `App\Support\Allergens` (PHP) et dans
 * `packages/shared-types`. Un ajout d'un seul côté ferait refuser par le
 * client un code que l'API accepte, ou l'inverse.
 */
describe("codes d'allergènes", () => {
  it("sont identiques côté API et côté contrat partagé", () => {
    const php = readFileSync(
      resolve(__dirname, "../../../api/app/Support/Allergens.php"),
      "utf8",
    );
    const block = /public const CODES = \[([\s\S]*?)\];/.exec(php);

    expect(block).not.toBeNull();

    const apiCodes = [...(block?.[1] ?? "").matchAll(/'([^']+)'/g)].map(
      (match) => match[1],
    );

    expect(apiCodes.length).toBeGreaterThan(0);
    expect([...ALLERGEN_CODES]).toEqual(apiCodes);
  });
});
