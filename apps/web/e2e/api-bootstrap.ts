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

/** Attente synchrone bornée : le helper reste utilisable en `beforeEach`. */
function sleepSync(milliseconds: number): void {
  Atomics.wait(new Int32Array(new SharedArrayBuffer(4)), 0, 0, milliseconds);
}

/**
 * Commande Docker répétée tant que le conteneur API n'est pas prêt. Un scénario
 * e2e simule une panne réseau en arrêtant l'API (`restaurateur.spec.ts`) :
 * les tests voisins doivent attendre son redémarrage, pas échouer sans rapport.
 */
function apiContainerIsRunning(): boolean {
  try {
    const output = execFileSync(
      "docker",
      ["compose", "ps", "--format", "json", "api"],
      { cwd: repoRoot(), encoding: "utf8" },
    ).trim();

    if (output === "") {
      return false;
    }

    const parsed = JSON.parse(output) as
      | { State?: string }
      | Array<{ State?: string }>;
    const services = Array.isArray(parsed) ? parsed : [parsed];

    return services.some((service) => service.State === "running");
  } catch {
    return false;
  }
}

function execDockerWithRetry(args: string[]): string {
  let lastError: unknown = null;
  let failuresWhileRunning = 0;

  for (let attempt = 0; attempt < 30; attempt += 1) {
    if (!apiContainerIsRunning()) {
      sleepSync(500);
      continue;
    }

    try {
      return execFileSync("docker", args, {
        cwd: repoRoot(),
        encoding: "utf8",
      });
    } catch (error: unknown) {
      // Un conteneur peut être "running" quelques dixièmes de seconde avant
      // d'accepter `exec` au redémarrage. On laisse passer cette fenêtre,
      // puis on rend l'erreur réelle : un défaut de commande ne doit pas être
      // masqué par une attente sans fin.
      lastError = error;
      failuresWhileRunning += 1;
      if (failuresWhileRunning > 5) {
        throw error;
      }
      sleepSync(500);
    }
  }

  throw (
    lastError ??
    new Error("Conteneur API indisponible pour une commande Docker e2e.")
  );
}

/**
 * Purge le cache applicatif Laravel et, avec lui, les quotas de throttle et
 * les compteurs de 429. Les lectures publiques ont 300 req/min par IP depuis
 * #54, mais la suite enchaîne plusieurs séries : cette purge assure que chaque
 * test mesure son périmètre, pas le quota des précédents.
 */
export function clearApiCache(): void {
  execDockerWithRetry([
    "compose",
    "exec",
    "-T",
    "api",
    "php",
    "artisan",
    "cache:clear",
  ]);
}

const ALLOWED_AUDIT_CLEANUP_ENVIRONMENTS = new Set(["local", "testing"]);

function runApiTinkerRaw(expression: string): string {
  return execDockerWithRetry([
    "compose",
    "exec",
    "-T",
    "api",
    "php",
    "artisan",
    "tinker",
    "--execute",
    expression,
  ]).trim();
}

/**
 * Exécute une expression PHP dans l'API locale, sans prompt. Réservé aux
 * scénarios e2e qui doivent poser ou nettoyer une fixture.
 *
 * Une expression qui utilise `nudutin.audit_prune` n'est acceptée qu'en
 * local/testing : une spec ne doit jamais effacer des traces d'audit
 * réelles.
 */
export function runApiTinker(expression: string): string {
  if (expression.includes("nudutin.audit_prune")) {
    const environment = runApiTinkerRaw("echo app()->environment();");

    if (!ALLOWED_AUDIT_CLEANUP_ENVIRONMENTS.has(environment)) {
      throw new Error(
        `Nettoyage d'audit refusé hors local/testing (APP_ENV=${environment}).`,
      );
    }
  }

  return runApiTinkerRaw(expression);
}
