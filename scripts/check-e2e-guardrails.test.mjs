import assert from "node:assert/strict";
import test from "node:test";
import { checkFile } from "./check-e2e-guardrails.mjs";

const SPEC = "apps/web/e2e/home.spec.ts";
const HELPER = "apps/web/e2e/api-bootstrap.ts";

test("refuse un repoRoot dupliqué dans une spec", () => {
  const violations = checkFile(SPEC, "function repoRoot() { return cwd; }");

  assert.equal(violations.length, 1);
  assert.equal(violations[0].label, "repoRoot dupliqué");
});

test("autorise repoRoot dans le helper", () => {
  assert.deepEqual(
    checkFile(HELPER, "export function repoRoot() { return cwd; }"),
    [],
  );
});

test("refuse un cache:clear dupliqué", () => {
  const violations = checkFile(
    SPEC,
    'execFileSync("php", ["artisan", "cache:clear"]);',
  );

  assert.equal(violations.length, 1);
  assert.equal(violations[0].label, "cache:clear dupliqué");
});

test("refuse une URL API figee dans une spec", () => {
  const violations = checkFile(
    SPEC,
    'const url = "http://localhost:8000/api/v1/restaurants";',
  );

  assert.equal(violations.length, 1);
  assert.equal(violations[0].label, "URL API en dur");
});

test("accepte une spec qui importe le helper", () => {
  const content = [
    'import { clearApiCache, repoRoot } from "./api-bootstrap";',
    "const apiUrl = process.env.NEXT_PUBLIC_API_URL;",
  ].join("\n");

  assert.deepEqual(checkFile(SPEC, content), []);
});

test("ignore les commentaires qui citent cache:clear ou l'URL", () => {
  const content = [
    "// La purge cache:clear refroidit l'API.",
    "// L'URL locale est http://localhost:8000 en développement.",
    "export const ready = true;",
  ].join("\n");

  assert.deepEqual(checkFile(SPEC, content), []);
});
