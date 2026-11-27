import { z } from "zod";

/**
 * Contrat d'authentification v1 (ticket #59).
 *
 * Les réponses du web et des futurs clients mobiles sont validées par ces
 * schémas : le profil ne contient jamais de mot de passe, de jeton de session
 * ni de hash.
 */
export const AuthUserSchema = z.object({
  id: z.number().int().positive(),
  name: z.string().min(1),
  /** Un compte client peut n'avoir qu'un téléphone (ticket #74). */
  email: z.string().email().nullable(),
  phone: z.string().min(1).nullable(),
  role: z.enum(["client", "restaurant", "admin"]),
  locale: z.string().min(2).max(5),
  email_verified: z.boolean(),
  email_verified_at: z.string().nullable(),
  created_at: z.string().nullable(),
});

export type AuthUser = z.infer<typeof AuthUserSchema>;

/** Réponse de connexion ou d'inscription (token absent en session web). */
export const AuthSessionResponseSchema = z.object({
  user: AuthUserSchema,
  token: z.string().min(1).optional(),
});

export const AuthMeResponseSchema = z.object({
  user: AuthUserSchema,
});

export const OkResponseSchema = z.object({
  ok: z.literal(true),
});

export type AuthSessionResponse = z.infer<typeof AuthSessionResponseSchema>;
export type AuthMeResponse = z.infer<typeof AuthMeResponseSchema>;
