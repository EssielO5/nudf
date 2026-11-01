import { execFileSync } from "node:child_process";

try {
  execFileSync("git", ["config", "core.hooksPath", ".githooks"], {
    stdio: "inherit",
  });
  console.log("Hooks Git actives: .githooks");
} catch {
  console.error("Git indisponible: hooks non actives.");
  process.exitCode = 1;
}
