import {
  AuthMeResponseSchema,
  type AuthUser,
} from "@nudf/shared-types";
import { sessionWrite } from "@/lib/session-client";

/**
 * Écritures du compte client dans le navigateur (ticket #74).
 *
 * Elles passent par la session Sanctum et le jeton CSRF, jamais par un token
 * exposé au JavaScript. Le serveur décide de la validité du profil.
 */
export interface ClientProfilePayload {
  name: string;
  email: string | null;
  phone: string | null;
  locale: string;
  current_password?: string;
}

export async function updateClientProfile(
  payload: ClientProfilePayload,
): Promise<AuthUser> {
  const parsed = AuthMeResponseSchema.parse(
    await sessionWrite("/api/v1/client/profile", "PUT", { ...payload }),
  );

  return parsed.user;
}
