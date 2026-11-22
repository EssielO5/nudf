#!/usr/bin/env node
import { existsSync } from "node:fs";
import { spawnSync } from "node:child_process";
import { pathToFileURL } from "node:url";
import { checkSecrets } from "./check-secrets.mjs";

function run(label, command, cwd = process.cwd()) {
  console.log(`\n[securite] ${label}`);

  const result = spawnSync(command, {
    cwd,
    shell: true,
    stdio: "inherit",
  });

  if (result.error !== undefined) {
    console.error(`[securite] ${label}: ${result.error.message}`);
    return false;
  }

  if (result.status !== 0) {
    console.error(`[securite] ${label}: echec (code ${result.status}).`);
    return false;
  }

  return true;
}

function runSecrets() {
  console.log("\n[securite] scan de secrets");

  const hits = checkSecrets("--all");

  if (hits.length === 0) {
    console.log("Aucun secret detecte.");
    return true;
  }

  for (const hit of hits) {
    console.error(`${hit.file}:${hit.line}: ${hit.label}`);
  }

  return false;
}

export function runSecurityChecks({ secretsOnly = false } = {}) {
  let ok = runSecrets();

  if (secretsOnly) {
    return ok;
  }

  if (!existsSync("apps/api/vendor/autoload.php")) {
    console.error(
      "[securite] apps/api/vendor absent. Lance composer install avant l'audit.",
    );
    return false;
  }

  ok = run("composer audit", "composer audit --abandoned=ignore", "apps/api") && ok;
  ok = run("pnpm audit", "pnpm audit --prod --audit-level=high") && ok;

  return ok;
}

function main() {
  const secretsOnly = process.argv.includes("--secrets-only");
  const ok = runSecurityChecks({ secretsOnly });

  if (!ok) {
    console.error(
      "\nGate securite en echec. Consulte docs/security-checklist.md et corrige avant de continuer.",
    );
    process.exit(1);
  }

  console.log("\nGate securite: OK.");
}

const isMain =
  process.argv[1] !== undefined &&
  import.meta.url === pathToFileURL(process.argv[1]).href;

if (isMain) {
  main();
}
