#!/usr/bin/env node
import { spawnSync } from "node:child_process";

const steps = [
  ["ESLint", "pnpm --filter web lint"],
  ["TypeScript", "pnpm --filter web typecheck"],
  ["Vitest", "pnpm --filter web test"],
  ["Tests des garde-fous", "pnpm test:hooks"],
  ["Garde-fous e2e", "pnpm check:guardrails"],
  ["Tirets", "pnpm check:dashes"],
  ["Securite", "pnpm check:security"],
];

const fullSteps = [
  ["Laravel Pint", "docker compose exec -T api vendor/bin/pint --test"],
  [
    "PHPUnit",
    "docker compose exec -T -e DB_HOST=postgres api vendor/bin/phpunit",
  ],
];

function run(label, command) {
  console.log(`\n[ci] ${label}`);

  const result = spawnSync(command, {
    shell: true,
    stdio: "inherit",
  });

  if (result.error !== undefined) {
    console.error(`[ci] ${label}: ${result.error.message}`);
    return false;
  }

  if (result.status !== 0) {
    console.error(`[ci] ${label}: echec (code ${result.status}).`);
    return false;
  }

  return true;
}

function main() {
  const full = process.argv.includes("--full");
  const selected = full ? [...steps, ...fullSteps] : steps;

  for (const [label, command] of selected) {
    if (!run(label, command)) {
      console.error(
        "\nGate local en echec. Corrige, puis relance pnpm check:ci.",
      );
      process.exit(1);
    }
  }

  console.log(
    `\nGate local: OK${full ? " (complet, API incluse)" : ""}.`,
  );
}

main();
