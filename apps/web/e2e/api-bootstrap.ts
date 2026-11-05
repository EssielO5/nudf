import { execFileSync } from "node:child_process";
import { existsSync } from "node:fs";
import path from "node:path";

/**
 * Racine du monorepo, que les tests soient lancés depuis `apps/web` ou la
 * racine. Partagé par les specs qui pilotent Docker (`cache:clear`, liens
 * signés, tinker) : une seule implémentation au lieu d une copie par fichier.
 */
export function repoRoot(): string {
  let current = process.cwd();

  for (;;) {
    if (existsSync(path.join(current, "docker-compose.yml"))) {
      return current;
    }

    const parent = path.dirname(current);
    if (parent === current) {
      throw new Error("Racine du monorepo introuvable (docker-compose.yml).");
    }
    current = parent;
  }
}

/**
 * Purge le cache applicatif Laravel et, avec lui, le quota du throttle API
 * partagé par tous les fetches SSR du serveur Next (60 req/min par IP).
 * Sans cette purge, un 429 hérité d un test précédent fausse la mesure ou
 * l assertion suivante.
 */
export function clearApiCache(): void {
  execFileSync(
    "docker",
    ["compose", "exec", "-T", "api", "php", "artisan", "cache:clear"],
    {
      cwd: repoRoot(),
      encoding: "utf8",
    },
  );
}
