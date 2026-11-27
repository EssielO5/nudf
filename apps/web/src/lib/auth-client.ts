import {
  AuthSessionResponseSchema,
  OkResponseSchema,
  type AuthSessionResponse,
} from "@nudf/shared-types";
import { ApiClientError } from "@/lib/api-error";
import { sessionWrite } from "@/lib/session-client";

/**
 * Client d'authentification navigateur (ticket #59).
 *
 * La session et le CSRF sont gérés par `session-client.ts`, partagé avec
 * l'onboarding et le back-office.
 */

export interface RegisterPayload {
  name: string;
  email: string;
  phone: string;
  password: string;
  password_confirmation: string;
}

/**
 * Inscription client (ticket #74). Le rôle est fixé par ce module, jamais
 * saisi : l'API refuse toute autre valeur que `client` ou `restaurant`.
 */
export interface ClientRegisterPayload {
  name: string;
  email: string | null;
  phone: string | null;
  password: string;
  password_confirmation: string;
  locale: string;
}

/**
 * Écriture JSON authentifiée : CSRF, erreur uniforme et corps déjà lu.
 * Les cinq écritures d'authentification passent par ce point unique.
 */
async function authWrite(
  path: string,
  body: Record<string, unknown> | null,
): Promise<unknown> {
  return sessionWrite(`/api/v1/auth${path}`, "POST", body);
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

export async function registerClient(
  payload: ClientRegisterPayload,
): Promise<AuthSessionResponse> {
  return sessionRequest("/register", { ...payload, role: "client" });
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
