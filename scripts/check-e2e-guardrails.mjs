#!/usr/bin/env node
import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { pathToFileURL } from "node:url";

/**
 * Garde-fous e2e : le helper de bootstrap doit rester unique, et l'URL de
 * l'API ne doit pas être figée dans une spec.
 *
 * `--staged` contrôle les specs modifiées (pre-commit). `--all` est un audit
 * manuel de tout le dossier e2e, à brancher en CI quand la dette du ticket
 * navigation est soldée.
 */

const E2E_PREFIX = "apps/web/e2e/";
const ALLOWED_FILES = new Set([
  "apps/web/e2e/api-bootstrap.ts",
  "apps/web/e2e/config.ts",
]);

const RULES = [
  {
    label: "repoRoot dupliqué",
    matches: (content) => /function\s+repoRoot\s*\(/.test(content),
    hint: "importe repoRoot depuis api-bootstrap.ts",
  },
  {
    label: "cache:clear dupliqué",
    matches: (content) => /cache:clear/.test(content),
    hint: "utilise clearApiCache() depuis api-bootstrap.ts",
  },
  {
    label: "URL API en dur",
    matches: (content) => /https?:\/\/localhost:8000/.test(content),
    hint: "lis process.env.NEXT_PUBLIC_API_URL via un helper unique",
  },
];

export function isCommentLine(line) {
  const trimmed = line.trimStart();
  return (
    trimmed.startsWith("//") ||
    trimmed.startsWith("*") ||
    trimmed.startsWith("/*") ||
    trimmed.startsWith("#")
  );
}

export function checkFile(file, content) {
  if (ALLOWED_FILES.has(file)) {
    return [];
  }

  const code = content
    .split(/\r?\n/)
    .filter((line) => !isCommentLine(line))
    .join("\n");

  return RULES.filter((rule) => rule.matches(code)).map((rule) => ({
    file,
    label: rule.label,
    hint: rule.hint,
  }));
}

function stagedFiles() {
  return execFileSync(
    "git",
    ["diff", "--cached", "--name-only", "--diff-filter=ACM"],
    { encoding: "utf8" },
  )
    .split(/\r?\n/)
    .filter(
      (file) => file.startsWith(E2E_PREFIX) && file.endsWith(".ts"),
    );
}

function trackedFiles() {
  return execFileSync("git", ["ls-files", E2E_PREFIX], { encoding: "utf8" })
    .split(/\r?\n/)
    .filter((file) => file.endsWith(".ts"));
}

function stagedContent(file) {
  return execFileSync("git", ["show", `:${file}`], { encoding: "utf8" });
}

function worktreeContent(file) {
  return readFileSync(file, "utf8");
}

function main() {
  const mode = process.argv[2];
  let violations = [];

  if (mode === "--staged") {
    for (const file of stagedFiles()) {
      violations = violations.concat(
        checkFile(file, stagedContent(file)),
      );
    }
  } else if (mode === "--all") {
    for (const file of trackedFiles()) {
      violations = violations.concat(
        checkFile(file, worktreeContent(file)),
      );
    }
  } else {
    console.error("Usage: check-e2e-guardrails.mjs --staged | --all");
    process.exit(2);
  }

  if (violations.length === 0) {
    return;
  }

  console.error("Garde-fous e2e : violations détectées.");
  for (const violation of violations) {
    console.error(
      `  ${violation.file}: ${violation.label}. ${violation.hint}.`,
    );
  }
  process.exit(1);
}

const isMain =
  process.argv[1] !== undefined &&
  import.meta.url === pathToFileURL(process.argv[1]).href;

if (isMain) {
  main();
}
