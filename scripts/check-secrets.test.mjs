import assert from "node:assert/strict";
import test from "node:test";
import { findSecrets, isForbiddenEnvFile } from "./check-secrets.mjs";

test("refuse un fichier .env versionne", () => {
  assert.equal(isForbiddenEnvFile(".env"), true);
  assert.equal(isForbiddenEnvFile("apps/api/.env"), true);
  assert.equal(isForbiddenEnvFile(".env.local"), true);
  assert.equal(isForbiddenEnvFile(".env.example"), false);
  assert.equal(isForbiddenEnvFile("apps/api/.env.example"), false);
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
