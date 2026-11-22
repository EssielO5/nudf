#!/usr/bin/env node
import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { pathToFileURL } from "node:url";

const FORBIDDEN_ENV_FILE = /(^|\/)\.env(\.(?!example(?:\.|$))[^/]*)?$/;

const SECRET_PATTERNS = [
  {
    id: "private-key",
    label: "cle privee",
    regex: /-----BEGIN (?:RSA |EC |OPENSSH |PGP )?PRIVATE KEY-----/,
  },
  {
    id: "aws-access-key",
    label: "cle AWS",
    regex: /\bAKIA[0-9A-Z]{16}\b/,
  },
  {
    id: "github-token",
    label: "token GitHub",
    regex: /\bgh[pousr]_[A-Za-z0-9]{36,}\b/,
  },
  {
    id: "stripe-live",
    label: "cle Stripe live",
    regex: /\bsk_live_[A-Za-z0-9]{16,}\b/,
  },
  {
    id: "slack-token",
    label: "token Slack",
    regex: /\bxox[baprs]-[A-Za-z0-9-]{10,}\b/,
  },
  {
    id: "google-api-key",
    label: "cle Google API",
    regex: /\bAIza[0-9A-Za-z_-]{35}\b/,
  },
  {
    id: "openai-key",
    label: "cle OpenAI",
    regex: /\bsk-[A-Za-z0-9]{32,}\b/,
  },
];

const ENV_SECRET_KEYS = [
  "APP_KEY",
  "AWS_SECRET_ACCESS_KEY",
  "CLOUDINARY_SECRET",
  "DB_PASSWORD",
  "FEDAPAY_SECRET_KEY",
  "FEDAPAY_WEBHOOK_SECRET",
  "MAIL_PASSWORD",
  "PUSHER_APP_SECRET",
  "SENTRY_LARAVEL_DSN",
];

const PLACEHOLDERS = new Set([
  "",
  "0",
  "false",
  "null",
  "true",
  "changeme",
  "change-me",
  "password",
  "secret",
  "nudutin_dev_only",
]);

export function isForbiddenEnvFile(file) {
  return FORBIDDEN_ENV_FILE.test(file.replaceAll("\\", "/"));
}

function isPlaceholder(value) {
  const normalized = value.trim().replace(/^["']|["']$/g, "").toLowerCase();

  return (
    PLACEHOLDERS.has(normalized) ||
    normalized.startsWith("${") ||
    normalized.startsWith("<") ||
    normalized.startsWith("your-") ||
    normalized.startsWith("xxx")
  );
}

export function findSecrets(file, text) {
  const hits = [];

  if (isForbiddenEnvFile(file)) {
    hits.push({
      file,
      line: 1,
      label: "fichier .env versionne",
    });
  }

  const lines = text.split(/\r?\n/);

  for (let index = 0; index < lines.length; index += 1) {
    const line = lines[index];

    for (const pattern of SECRET_PATTERNS) {
      if (pattern.regex.test(line)) {
        hits.push({
          file,
          line: index + 1,
          label: pattern.label,
        });
      }
    }

    const assignment = line.match(/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/);
    if (assignment === null) {
      continue;
    }

    const [, key, rawValue] = assignment;
    if (!ENV_SECRET_KEYS.includes(key) || isPlaceholder(rawValue)) {
      continue;
    }

    // Les valeurs de developpement locales connues ne sont pas des secrets.
    if (/^nudutin_dev_only$/i.test(rawValue.trim())) {
      continue;
    }

    hits.push({
      file,
      line: index + 1,
      label: `variable sensible ${key}`,
    });
  }

  return hits;
}

function listFiles(mode) {
  const args =
    mode === "--staged"
      ? ["diff", "--cached", "--name-only", "-z", "--diff-filter=ACM"]
      : ["ls-files", "-z"];

  return execFileSync("git", args, { encoding: "utf8" })
    .split("\0")
    .filter(Boolean);
}

function checkFiles(files) {
  const hits = [];

  for (const file of files) {
    let content;
    try {
      content = readFileSync(file);
    } catch {
      continue;
    }

    if (content.includes(0)) {
      continue;
    }

    hits.push(...findSecrets(file, content.toString("utf8")));
  }

  return hits;
}

export function checkSecrets(mode = "--all") {
  return checkFiles(listFiles(mode));
}

function report(hits) {
  for (const hit of hits) {
    console.error(`${hit.file}:${hit.line}: ${hit.label}`);
  }
}

function main() {
  const mode = process.argv[2] ?? "--all";

  if (mode !== "--all" && mode !== "--staged") {
    console.error("Usage: check-secrets.mjs [--all|--staged]");
    process.exit(2);
  }

  const hits = checkSecrets(mode);

  if (hits.length > 0) {
    report(hits);
    console.error(
      "Secret potentiel detecte. Retire la valeur, utilise une variable d'environnement, puis relance.",
    );
    process.exit(1);
  }

  console.log(`Secrets: aucun secret detecte (${mode}).`);
}

const isMain =
  process.argv[1] !== undefined &&
  import.meta.url === pathToFileURL(process.argv[1]).href;

if (isMain) {
  main();
}
