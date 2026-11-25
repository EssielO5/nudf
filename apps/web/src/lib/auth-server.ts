import {
  AuthMeResponseSchema,
  type AuthUser,
} from "@nudf/shared-types";
import { API_URL } from "@/lib/api-url";
import { siteUrlFromEnv } from "@/lib/seo";

/**
 * Session courante lue côté serveur Next (ticket #59).
 *
 * Le cookie de session Sanctum est posé sur l'hôte localhost, donc le serveur
 * Next le reçoit aussi. On le transmet à `GET /api/v1/auth/me` avec l'origine
 * du SPA : `EnsureFrontendRequestsAreStateful` ouvre alors la session. Toute
 * erreur est traitée comme « non connecté » (fail closed) : une page privée
 * ne s'affiche jamais sur une réponse ambiguë.
 */
export async function getSessionUser(): Promise<AuthUser | null> {
  const { cookies } = await import("next/headers");
  const cookieHeader = (await cookies()).toString();

  if (cookieHeader === "") {
    return null;
  }

  try {
    const response = await fetch(`${API_URL}/api/v1/auth/me`, {
      cache: "no-store",
      headers: {
        Accept: "application/json",
        Cookie: cookieHeader,
        Origin: new URL(siteUrlFromEnv()).origin,
      },
    });

    if (!response.ok) {
      return null;
    }

    const parsed = AuthMeResponseSchema.safeParse(
      await response.json().catch(() => null),
    );

    return parsed.success ? parsed.data.user : null;
  } catch {
    // API indisponible : la page privée ne s'affiche pas, le visiteur est
    // traité comme non connecté plutôt que de recevoir une erreur interne.
    return null;
  }
}
