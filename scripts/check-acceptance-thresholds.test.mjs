import assert from "node:assert/strict";
import test from "node:test";
import {
  findThresholdChanges,
  parseOwnerDecision,
  validateOwnerDecision,
} from "./check-acceptance-thresholds.mjs";

function diffFor(file, addedLines) {
  return [
    `diff --git a/${file} b/${file}`,
    "index 1111111..2222222 100644",
    `--- a/${file}`,
    `+++ b/${file}`,
    `@@ -1,1 +1,${addedLines.length} @@`,
    ...addedLines.map((line) => `+${line}`),
  ].join("\n");
}

test("détecte un budget numérique ajouté dans une spec e2e", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/e2e/navigation.spec.ts", [
      "  assertBudget(metrics, 8000);",
    ]),
  );

  assert.equal(hits.length, 1);
  assert.equal(hits[0].file, "apps/web/e2e/navigation.spec.ts");
  assert.equal(hits[0].text, "assertBudget(metrics, 8000);");
});

test("détecte une assertion de durée numérique", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/e2e/navigation.spec.ts", [
      "  expect(durationMs).toBeLessThan(1500);",
    ]),
  );

  assert.equal(hits.length, 1);
});

test("détecte une augmentation de timeout", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/e2e/navigation.spec.ts", [
      '  await expect(page.locator("main")).toBeVisible({ timeout: 15000 });',
    ]),
  );

  assert.equal(hits.length, 1);
});

test("ignore un commentaire qui cite une valeur", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/e2e/navigation.spec.ts", [
      "  // budget 8000 ms, cible 1500 ms",
    ]),
  );

  assert.equal(hits.length, 0);
});

test("détecte une suppression de seuil", () => {
  const diff = [
    "diff --git a/apps/web/e2e/navigation.spec.ts b/apps/web/e2e/navigation.spec.ts",
    "--- a/apps/web/e2e/navigation.spec.ts",
    "+++ b/apps/web/e2e/navigation.spec.ts",
    "@@ -1,2 +1,1 @@",
    "-  assertBudget(metrics, 1500);",
    "   return metrics;",
  ].join("\n");

  const hits = findThresholdChanges(diff);
  assert.equal(hits.length, 1);
  assert.equal(hits[0].file, "apps/web/e2e/navigation.spec.ts");
  assert.equal(hits[0].line, 1);
  assert.equal(hits[0].text, "assertBudget(metrics, 1500);");
});

test("ignore un fichier de budgets hors e2e", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/src/budgets.ts", ["export const ctaMs = 1500;"]),
  );

  assert.equal(hits.length, 0);
});

test("ignore un timeout d'orchestration du prefetch", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/e2e/navigation.spec.ts", [
      "const PREFETCH_TIMEOUT_MS = 20000;",
    ]),
  );

  assert.equal(hits.length, 0);
});

test("ignore le timeout global de Playwright", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/playwright.config.ts", ["  timeout: 60000,"]),
  );

  assert.equal(hits.length, 0);
});

test("détecte un fichier de budgets dédié", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/e2e/budgets.ts", ["export const ctaMs = 1500;"]),
  );

  assert.equal(hits.length, 1);
});

test("détecte un seuil nommé dans une spec", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/e2e/navigation.spec.ts", [
      "const SEUIL_MS = 1500;",
    ]),
  );

  assert.equal(hits.length, 1);
});

test("détecte un seuil MAX de durée", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/e2e/navigation.spec.ts", [
      "const MAX_TIMEOUT_MS = 20000;",
    ]),
  );

  assert.equal(hits.length, 1);
});

test("ignore un nombre de tentatives de préchauffage", () => {
  const hits = findThresholdChanges(
    diffFor("apps/web/e2e/navigation.spec.ts", [
      "const API_WARMUP_MAX_ATTEMPTS = 5;",
    ]),
  );

  assert.equal(hits.length, 0);
});

test("accepte une décision propriétaire datée et sourcée", () => {
  const decision = parseOwnerDecision(
    "test(web): budget\n\nOwner-decision: 2026-11-05 plan §13",
  );

  assert.deepEqual(decision, { date: "2026-11-05", source: "plan §13" });
  assert.equal(
    validateOwnerDecision(decision, new Date("2026-11-06T00:00:00Z")),
    null,
  );
});

test("refuse une décision absente", () => {
  assert.equal(validateOwnerDecision(null), "ligne Owner-decision absente");
});

test("refuse une date invalide ou future", () => {
  assert.equal(
    validateOwnerDecision(
      { date: "2026-02-30", source: "plan §13" },
      new Date("2026-11-06T00:00:00Z"),
    ),
    "date invalide",
  );
  assert.equal(
    validateOwnerDecision(
      { date: "2026-12-01", source: "plan §13" },
      new Date("2026-11-06T00:00:00Z"),
    ),
    "date dans le futur",
  );
});

test("refuse une source sans plan ni ADR", () => {
  assert.equal(
    validateOwnerDecision(
      { date: "2026-11-05", source: "parce que je le veux" },
      new Date("2026-11-06T00:00:00Z"),
    ),
    "source sans mention de plan ou d'ADR",
  );
});
