#!/usr/bin/env node
import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { pathToFileURL } from "node:url";
import { isComment } from "./lib/comment-lines.mjs";

/**
 * Garde-fou de commit : un seuil, un budget ou un timeout d'assertion qui
 * change dans les tests e2e exige une décision propriétaire datée, citée
 * dans le message de commit.
 *
 * Le script vérifie la forme de la citation, pas son authenticité : la revue
 * vérifie que la décision citée existe dans le plan ou un ADR.
 */

const E2E_DIR = /^apps\/web\/e2e\//;
const THRESHOLD_FILE =
  /^apps\/web\/e2e\/(?:[^/]+\/)*(?:budgets?|thresholds?)\.(?:ts|js|mjs)$/i;

const THRESHOLD_CODE = [
  /assertBudget\s*\([^)]*\d/,
  /toBeLessThan\s*\(\s*\d/,
  /timeout\s*:\s*\d+/i,
  /(?:BUDGET|THRESHOLD|LIMIT|SEUIL|MAX_(?:MS|TIME|TIMEOUT|DURATION|BYTES|SIZE))\w*\s*[:=]\s*\d/i,
];

const OWNER_DECISION = /^Owner-decision:\s*(\d{4}-\d{2}-\d{2})\s+(.+)$/m;

function isThresholdLine(file, line) {
  if (file === "" || isComment(line)) {
    return false;
  }

  const inE2e = E2E_DIR.test(file);
  const thresholdFile = THRESHOLD_FILE.test(file);
  const thresholdCode = THRESHOLD_CODE.some((pattern) => pattern.test(line));

  return (inE2e && thresholdCode) || thresholdFile;
}

/**
 * Retourne les lignes ajoutées ou supprimées qui ressemblent à un seuil.
 * Une suppression compte : retirer `assertBudget(metrics, 1500)` déplace le
 * critère autant que le modifier. Les commentaires sont ignorés.
 *
 * Les timeouts d'orchestration (`PREFETCH_TIMEOUT_MS`, timeout global de
 * Playwright) ne sont pas des budgets d'acceptation : ils sont hors du motif
 * de seuil et documentés dans l'ADR-016.
 */
export function findThresholdChanges(diff) {
  const hits = [];
  let file = "";
  let oldLine = 0;
  let newLine = 0;

  for (const raw of diff.split(/\r?\n/)) {
    if (raw.startsWith("+++ b/")) {
      file = raw.slice(6).trim();
      oldLine = 0;
      newLine = 0;
      continue;
    }

    if (raw.startsWith("--- a/")) {
      continue;
    }

    if (raw.startsWith("@@")) {
      const oldMatch = raw.match(/-(\d+)/);
      const newMatch = raw.match(/\+(\d+)/);
      oldLine = oldMatch ? Number(oldMatch[1]) : 0;
      newLine = newMatch ? Number(newMatch[1]) : 0;
      continue;
    }

    if (raw.startsWith("+")) {
      const line = raw.slice(1);

      if (isThresholdLine(file, line)) {
        hits.push({ file, line: newLine, text: line.trim() });
      }

      newLine += 1;
      continue;
    }

    if (raw.startsWith("-")) {
      const line = raw.slice(1);

      if (isThresholdLine(file, line)) {
        hits.push({ file, line: oldLine, text: line.trim() });
      }

      oldLine += 1;
      continue;
    }

    if (raw.startsWith(" ")) {
      oldLine += 1;
      newLine += 1;
    }
  }

  return hits;
}

export function parseOwnerDecision(message) {
  const match = message.match(OWNER_DECISION);
  if (match === null) {
    return null;
  }
  return { date: match[1], source: match[2].trim() };
}

export function validateOwnerDecision(decision, today = new Date()) {
  if (decision === null) {
    return "ligne Owner-decision absente";
  }

  const parts = decision.date.split("-").map(Number);
  const [year, month, day] = parts;
  if (
    parts.length !== 3 ||
    !Number.isInteger(year) ||
    !Number.isInteger(month) ||
    !Number.isInteger(day)
  ) {
    return "date invalide";
  }

  const timestamp = Date.UTC(year, month - 1, day);
  const date = new Date(timestamp);
  if (
    date.getUTCFullYear() !== year ||
    date.getUTCMonth() !== month - 1 ||
    date.getUTCDate() !== day
  ) {
    return "date invalide";
  }

  const todayUtc = Date.UTC(
    today.getUTCFullYear(),
    today.getUTCMonth(),
    today.getUTCDate(),
  );
  if (timestamp > todayUtc) {
    return "date dans le futur";
  }

  if (!/plan|ADR-/i.test(decision.source)) {
    return "source sans mention de plan ou d'ADR";
  }

  if (decision.source.length < 6) {
    return "source trop courte pour être vérifiable";
  }

  return null;
}

function main() {
  const mode = process.argv[2];

  if (mode !== "--message") {
    console.error("Usage: check-acceptance-thresholds.mjs --message <fichier>");
    process.exit(2);
  }

  const messageFile = process.argv[3];
  if (messageFile === undefined) {
    console.error("Usage: check-acceptance-thresholds.mjs --message <fichier>");
    process.exit(2);
  }

  const message = readFileSync(messageFile, "utf8");
  const diff = execFileSync(
    "git",
    [
      "diff",
      "--cached",
      "--unified=0",
      "--no-color",
      "--diff-filter=ACM",
    ],
    { encoding: "utf8" },
  );

  const hits = findThresholdChanges(diff);
  if (hits.length === 0) {
    return;
  }

  const decision = parseOwnerDecision(message);
  const error = validateOwnerDecision(decision);

  if (error !== null) {
    console.error(
      "Commit bloqué : un seuil ou critère d'acceptation change sans décision propriétaire datée.",
    );
    for (const hit of hits) {
      console.error(`  ${hit.file}:${hit.line}: ${hit.text}`);
    }
    console.error(`  ${error}`);
    console.error(
      "Ajoute une ligne de commit : Owner-decision: AAAA-MM-JJ plan §... | ADR-...",
    );
    process.exit(1);
  }
}

const isMain =
  process.argv[1] !== undefined &&
  import.meta.url === pathToFileURL(process.argv[1]).href;

if (isMain) {
  main();
}
