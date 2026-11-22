import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import test from "node:test";
import { fileURLToPath } from "node:url";
import { findSecrets, isForbiddenEnvFile } from "./check-secrets.mjs";

const repoRoot = fileURLToPath(new URL("..", import.meta.url));

function isIgnoredByGit(file) {
  try {
    execFileSync("git", ["check-ignore", "--no-index", "--quiet", file], {
      cwd: repoRoot,
      stdio: "ignore",
    });

    return true;
  } catch (error) {
    if (error.status === 1) {
      return false;
    }

    throw error;
  }
}

test("refuse un fichier .env versionne", () => {
  assert.equal(isForbiddenEnvFile(".env"), true);
  assert.equal(isForbiddenEnvFile("apps/api/.env"), true);
  assert.equal(isForbiddenEnvFile(".env.local"), true);
  assert.equal(isForbiddenEnvFile(".env.example"), false);
  assert.equal(isForbiddenEnvFile("apps/api/.env.example"), false);
});

test("git ignore les fichiers .env et leurs variantes imbriquees", () => {
  const files = [
    ".env",
    "apps/api/.env",
    "apps/web/.env.local",
    "apps/web/.env.production",
    "docs/.env.testing",
    "packages/shared-types/.env",
  ];

  for (const file of files) {
    assert.equal(
      isIgnoredByGit(file),
      true,
      `${file} doit rester ignore par git`,
    );
  }
});

test("git laisse les .env.example suivis a tous les niveaux", () => {
  const files = [
    ".env.example",
    "apps/api/.env.example",
    "apps/web/.env.example",
  ];

  for (const file of files) {
    assert.equal(isIgnoredByGit(file), false, `${file} doit rester suivi`);
  }
});

test("detecte une cle AWS", () => {
  const fake = ["AKIA", "A".repeat(16)].join("");
  const hits = findSecrets("config.txt", `aws_key = ${fake}`);

  assert.equal(hits.length, 1);
  assert.equal(hits[0].label, "cle AWS");
});

test("detecte une cle privee", () => {
  const fake = ["-----BEGIN ", "PRIVATE KEY-----"].join("");
  const hits = findSecrets("id_rsa", fake);

  assert.equal(hits.length, 1);
  assert.equal(hits[0].label, "cle privee");
});

test("detecte une variable sensible non vide", () => {
  const fake = ["FEDAPAY_SECRET_KEY=", "fp_live_", "x".repeat(16)].join("");
  const hits = findSecrets("production.env", fake);

  assert.equal(hits.length, 1);
  assert.equal(hits[0].label, "variable sensible FEDAPAY_SECRET_KEY");
});

test("ignore les valeurs vides et les placeholders", () => {
  const text = [
    "FEDAPAY_SECRET_KEY=",
    "PUSHER_APP_SECRET=null",
    "DB_PASSWORD=nudutin_dev_only",
    "MAIL_PASSWORD=${MAIL_PASSWORD}",
  ].join("\n");

  assert.deepEqual(findSecrets("example.txt", text), []);
});

test("ignore un fichier sans secret", () => {
  const text = [
    "APP_NAME=Nudutin",
    "APP_ENV=local",
    "CACHE_STORE=redis",
  ].join("\n");

  assert.deepEqual(findSecrets("config.txt", text), []);
});

test("detecte un token GitHub", () => {
  const fake = ["ghp_", "A".repeat(36)].join("");
  const hits = findSecrets("notes.md", `token: ${fake}`);

  assert.equal(hits.length, 1);
  assert.equal(hits[0].label, "token GitHub");
});
