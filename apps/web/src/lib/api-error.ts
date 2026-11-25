import { ApiErrorSchema } from "@nudf/shared-types";

/**
 * Erreur API uniforme (ADR-005) dans un module sans dépendance serveur.
 *
 * Séparé de `api-client.ts` pour que les formulaires navigateur puissent
 * lever et reconnaître la même erreur sans embarquer le client SSR (#59).
 */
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
 * écritures.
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
