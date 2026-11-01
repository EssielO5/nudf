import { execFileSync } from "node:child_process";

function git(args) {
  return execFileSync("git", args, { encoding: "utf8" }).trim();
}

let failed = false;

const status = git(["status", "--porcelain"]);
if (status !== "") {
  console.error("Arbre de travail non propre:");
  console.error(status);
  failed = true;
}

let upstream = "";
try {
  upstream = git(["rev-parse", "--abbrev-ref", "--symbolic-full-name", "@{u}"]);
} catch {
  console.error("Aucune branche amont: pousse la branche avant de clôturer le lot.");
  failed = true;
}

if (upstream !== "") {
  const ahead = Number(git(["rev-list", "--count", "@{u}..HEAD"]));

  if (ahead > 0) {
    console.error(`Branche en avance de ${ahead} commit(s) sur ${upstream}.`);
    failed = true;
  }
}

if (failed) {
  console.error("Lot non propre: commite, nettoie et pousse avant de fermer.");
  process.exit(1);
}

console.log(`Lot propre: arbre vide, branche à jour (${upstream}).`);
