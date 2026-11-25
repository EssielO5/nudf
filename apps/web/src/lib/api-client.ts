import { ApiErrorSchema } from "@nudf/shared-types";
import { API_URL } from "@/lib/api-url";

export class ApiClientError extends Error {
  constructor(
    public readonly status: number,
    public readonly code: string,
    message: string,
    public readonly details: unknown,
  ) {
    super(message);
    this.name = "ApiClientError";
  }
}

export type QueryParams = Record<string, string | number | undefined>;

/** En-tête de la clé de service SSR, partagé avec l'API (ticket #54). */
const SSR_SERVICE_KEY_HEADER = "X-NuDF-SSR-Key";

/** IP visiteuse transmise à l'API pour le quota SSR par visiteur (#54). */
const SSR_CLIENT_IP_HEADER = "X-NuDF-Client-IP";

/**
 * Première IP du proxy Next, utilisée pour le quota SSR par visiteur.
 *
 * `X-Real-IP` est préféré quand le proxy le pose ; sinon la première entrée de
 * `X-Forwarded-For` est le client d'origine. L'API valide le format et ne
 * l'utilise qu'après la clé de service. Le proxy de déploiement doit écraser
 * ces en-têtes entrants pour qu'un client ne puisse pas les falsifier.
 */
export function visitorIpFromHeaders(headers: {
  get(name: string): string | null;
}): string | undefined {
  const realIp = headers.get("x-real-ip")?.trim();

  if (realIp !== undefined && realIp !== "") {
    return realIp;
  }

  const forwarded = headers.get("x-forwarded-for")?.split(",")[0]?.trim();

  return forwarded === undefined || forwarded === "" ? undefined : forwarded;
}

/** IP du visiteur dans le rendu serveur ; absente hors requête Next. */
async function visitorIp(): Promise<string | undefined> {
  try {
    const { headers } = await import("next/headers");

    return visitorIpFromHeaders(await headers());
  } catch {
    return undefined;
  }
}

/**
 * En-têtes serveur à serveur : clé de service et IP visiteuse.
 *
 * `API_SERVICE_KEY` n'est pas préfixée `NEXT_PUBLIC_` : Next ne l'inline pas
 * dans le bundle client. Le garde `window` ajoute une seconde barrière : même
 * importé par erreur dans un composant client, un appel navigateur ne porte
 * jamais la clé. Les écritures publiques (clic de contact) n'utilisent pas ce
 * client et ne peuvent donc pas la réutiliser.
 */
async function ssrServiceHeaders(): Promise<Record<string, string>> {
  if (typeof window !== "undefined") {
    return {};
  }

  const key = process.env.API_SERVICE_KEY?.trim();

  if (key === undefined || key.length === 0) {
    return {};
  }

  const headers: Record<string, string> = {
    [SSR_SERVICE_KEY_HEADER]: key,
  };
  const clientIp = await visitorIp();

  if (clientIp !== undefined) {
    headers[SSR_CLIENT_IP_HEADER] = clientIp;
  }

  return headers;
}

/**
 * Vrai quand l'API a refusé un champ précis (422 `VALIDATION_FAILED`).
 * Sert à traduire une page hors bornes en 404 côté web, sans masquer les
 * autres erreurs de validation derrière la mauvaise page.
 */
export function isValidationErrorFor(
  error: unknown,
  field: string,
): boolean {
  return (
    error instanceof ApiClientError &&
    error.status === 422 &&
    error.code === "VALIDATION_FAILED" &&
    typeof error.details === "object" &&
    error.details !== null &&
    field in error.details
  );
}

/**
 * Transforme une réponse d'erreur API en `ApiClientError`, avec le format
 * uniforme de `docs/annexes/error-codes.md`. Partagé par les lectures et les
 * écritures du lien magique.
 */
export function apiErrorFrom(
  response: Response,
  data: unknown,
): ApiClientError {
  const parsed = ApiErrorSchema.safeParse(data);

  return new ApiClientError(
    response.status,
    parsed.success ? parsed.data.error.code : "HTTP_ERROR",
    parsed.success ? parsed.data.error.message : `Erreur ${response.status}`,
    parsed.success ? parsed.data.error.details : null,
  );
}

/**
 * GET JSON typé depuis l'API Laravel. Les pages serveur valident la réponse
 * avec les schémas Zod de `@nudf/shared-types` (contrat unique).
 */
export async function apiGet(
  path: string,
  params?: QueryParams,
): Promise<unknown> {
  const url = new URL(`/api/v1${path}`, API_URL);
  for (const [key, value] of Object.entries(params ?? {})) {
    if (value !== undefined && value !== "") {
      url.searchParams.set(key, String(value));
    }
  }

  const response = await fetch(url, {
    headers: {
      Accept: "application/json",
      ...(await ssrServiceHeaders()),
    },
  });
  const data: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    throw apiErrorFrom(response, data);
  }

  return data;
}
