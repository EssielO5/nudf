import {
  AuthSessionResponseSchema,
  OkResponseSchema,
  type AuthSessionResponse,
} from "@nudf/shared-types";
import { ApiClientError, apiErrorFrom } from "@/lib/api-error";
import { API_URL } from "@/lib/api-url";

/**
 * Client d'authentification navigateur (ticket #59).
 *
 * Sanctum stateful : le cookie CSRF est obtenu une fois via
 * `/sanctum/csrf-cookie`, puis renvoyé dans `X-XSRF-TOKEN`. Toutes les
 * requêtes portent `credentials: "include"` pour que la session et le cookie
 * CSRF traversent l'origine API (localhost:8000 -> web localhost:3000).
 */

const CSRF_COOKIE = "XSRF-TOKEN";

export interface RegisterPayload {
  name: string;
  email: string;
  phone: string;
  password: string;
  password_confirmation: string;
}

function readCookie(name: string): string | null {
  if (typeof document === "undefined") {
    return null;
  }

  const prefix = `${name}=`;
  const entry = document.cookie
    .split(";")
    .map((part) => part.trim())
    .find((part) => part.startsWith(prefix));

  if (entry === undefined) {
    return null;
  }

  try {
    return decodeURIComponent(entry.slice(prefix.length));
  } catch {
    return entry.slice(prefix.length);
  }
}

async function ensureCsrfCookie(force = false): Promise<void> {
  if (!force && readCookie(CSRF_COOKIE) !== null) {
    return;
  }

  const response = await fetch(`${API_URL}/sanctum/csrf-cookie`, {
    credentials: "include",
    headers: { Accept: "application/json" },
  });

  if (!response.ok) {
    throw apiErrorFrom(response, await response.json().catch(() => null));
  }
}

async function authFetch(
  path: string,
  init: RequestInit,
  retryOnCsrf = true,
): Promise<Response> {
  await ensureCsrfCookie();

  const token = readCookie(CSRF_COOKIE);
  const response = await fetch(`${API_URL}/api/v1/auth${path}`, {
    ...init,
    credentials: "include",
    headers: {
      Accept: "application/json",
      "X-Requested-With": "XMLHttpRequest",
      ...(init.body === undefined ? {} : { "Content-Type": "application/json" }),
      ...(token === null ? {} : { "X-XSRF-TOKEN": token }),
      ...init.headers,
    },
  });

  // Jeton CSRF périmé (session expirée) : on le rafraîchit une seule fois.
  if (response.status === 419 && retryOnCsrf) {
    await ensureCsrfCookie(true);

    return authFetch(path, init, false);
  }

  return response;
}

async function readJson(response: Response): Promise<unknown> {
  return response.json().catch(() => null);
}

/**
 * Écriture JSON authentifiée : CSRF, erreur uniforme et corps déjà lu.
 * Les cinq écritures d'authentification passent par ce point unique.
 */
async function authWrite(
  path: string,
  body: Record<string, unknown> | null,
): Promise<unknown> {
  const response = await authFetch(path, {
    method: "POST",
    ...(body === null ? {} : { body: JSON.stringify(body) }),
  });
  const data = await readJson(response);

  if (!response.ok) {
    throw apiErrorFrom(response, data);
  }

  return data;
}

async function sessionRequest(
  path: string,
  body: Record<string, unknown>,
): Promise<AuthSessionResponse> {
  return AuthSessionResponseSchema.parse(await authWrite(path, body));
}

export async function register(
  payload: RegisterPayload,
): Promise<AuthSessionResponse> {
  return sessionRequest("/register", { ...payload });
}

export async function login(
  identifier: string,
  password: string,
): Promise<AuthSessionResponse> {
  return sessionRequest("/login", { identifier, password });
}

export async function logout(): Promise<void> {
  OkResponseSchema.parse(await authWrite("/logout", null));
}

export async function forgotPassword(email: string): Promise<void> {
  OkResponseSchema.parse(await authWrite("/forgot-password", { email }));
}

export async function resetPassword(payload: {
  token: string;
  email: string;
  password: string;
  password_confirmation: string;
}): Promise<void> {
  OkResponseSchema.parse(await authWrite("/reset-password", payload));
}

export async function resendVerification(): Promise<void> {
  OkResponseSchema.parse(await authWrite("/email/resend", null));
}

/**
 * Erreurs par champ d'un 422 `VALIDATION_FAILED`, pour les afficher sous
 * l'input concerné. Les autres codes restent des messages globaux.
 */
export function fieldErrors(error: unknown): Record<string, string[]> {
  if (!(error instanceof ApiClientError) || typeof error.details !== "object" || error.details === null) {
    return {};
  }

  const result: Record<string, string[]> = {};

  for (const [field, messages] of Object.entries(
    error.details as Record<string, unknown>,
  )) {
    if (Array.isArray(messages) && messages.every((message) => typeof message === "string")) {
      result[field] = messages;
    }
  }

  return result;
}

/**
 * Message affichable sans détail interne. Le 429 et le réseau ont un libellé
 * dédié ; les autres erreurs reprennent le message français de l'API.
 */
export function authErrorMessage(error: unknown, fallback: string): string {
  if (error instanceof ApiClientError) {
    if (error.status === 429) {
      return "Trop de tentatives. Réessayez dans une minute.";
    }

    if (error.status === 419) {
      return "Session expirée. Rechargez la page et réessayez.";
    }

    return error.message;
  }

  return fallback;
}
