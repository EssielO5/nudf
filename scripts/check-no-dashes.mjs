#!/usr/bin/env node
import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { pathToFileURL } from "node:url";

const AMPERSAND = String.fromCharCode(38);
const IMMUTABLE_ADR = /^DECISIONS\/ADR-.*\.md$/;

const BANNED = [
  { code: 0x2014, label: "tiret cadratin" },
  { code: 0x2013, label: "tiret demi-cadratin" },
  { text: `${AMPERSAND}mdash;`, label: "entite HTML mdash" },
  { text: `${AMPERSAND}ndash;`, label: "entite HTML ndash" },
];

export function findBanned(text) {
  const hits = [];
  const lines = text.split(/\r?\n/);

  for (let lineIndex = 0; lineIndex < lines.length; lineIndex += 1) {
    const line = lines[lineIndex];

    for (const item of BANNED) {
      if (typeof item.code === "number") {
        const char = String.fromCharCode(item.code);
        let index = line.indexOf(char);
        while (index !== -1) {
          hits.push({
            line: lineIndex + 1,
            column: index + 1,
            label: item.label,
          });
          index = line.indexOf(char, index + 1);
        }
      } else if (typeof item.text === "string") {
        let index = line.indexOf(item.text);
        while (index !== -1) {
          hits.push({
            line: lineIndex + 1,
            column: index + 1,
            label: item.label,
          });
          index = line.indexOf(item.text, index + 1);
        }
      }
    }
  }

  return hits;
}

function report(label, hits) {
  if (hits.length === 0) {
    return false;
  }

  for (const hit of hits) {
    console.error(`${label}:${hit.line}:${hit.column}: ${hit.label}`);
  }

  return true;
}

function checkStaged() {
  const diff = execFileSync(
    "git",
    ["diff", "--cached", "--unified=0", "--no-color", "--diff-filter=ACM"],
    { encoding: "utf8" },
  );

  let file = "(fichier inconnu)";
  let newLine = 0;
  let failed = false;

  for (const line of diff.split(/\r?\n/)) {
    if (line.startsWith("+++ b/")) {
      file = line.slice(6);
      continue;
    }

    if (line.startsWith("@@")) {
      const match = line.match(/\+(\d+)/);
      newLine = match ? Number(match[1]) : 0;
      continue;
    }

    if (line.startsWith("+")) {
      const hits = findBanned(line.slice(1)).map((hit) => ({
        ...hit,
        line: newLine,
      }));
      failed = report(file, hits) || failed;
      newLine += 1;
      continue;
    }

    if (line.startsWith(" ")) {
      newLine += 1;
    }
  }

  return failed;
}

function checkFile(label, file) {
  return report(label, findBanned(readFileSync(file, "utf8")));
}

function checkAll() {
  const files = execFileSync("git", ["ls-files", "-z"], {
    encoding: "utf8",
  })
    .split("\0")
    .filter(Boolean);

  let failed = false;
  let ignoredAdr = 0;

  for (const file of files) {
    if (IMMUTABLE_ADR.test(file)) {
      ignoredAdr += 1;
      continue;
    }

    const content = readFileSync(file);

    if (content.includes(0)) {
      continue;
    }

    failed = report(file, findBanned(content.toString("utf8"))) || failed;
  }

  if (ignoredAdr > 0) {
    console.log(`ADRs immuables ignores: ${ignoredAdr}`);
  }

  return failed;
}

function main() {
  const mode = process.argv[2];
  let failed = false;

  if (mode === "--staged") {
    failed = checkStaged();
  } else if (mode === "--message") {
    const file = process.argv[3];
    if (file === undefined) {
      console.error("Usage: --message <fichier>");
      process.exit(2);
    }
    failed = checkFile("message de commit", file);
  } else if (mode === "--file") {
    const file = process.argv[3];
    if (file === undefined) {
      console.error("Usage: --file <fichier>");
      process.exit(2);
    }
    failed = checkFile(file, file);
  } else if (mode === "--all") {
    failed = checkAll();
  } else {
    console.error("Usage: --staged | --message <fichier> | --file <fichier> | --all");
    process.exit(2);
  }

  if (failed) {
    console.error(
      "Commit bloque: remplace les tirets cadratins et demi-cadratins par des traits d'union ou reformule.",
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
