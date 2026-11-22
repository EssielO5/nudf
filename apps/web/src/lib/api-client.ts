import { ApiErrorSchema } from "@nudf/shared-types";

const API_URL =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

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
    headers: { Accept: "application/json" },
  });
  const data: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    throw apiErrorFrom(response, data);
  }

  return data;
}
