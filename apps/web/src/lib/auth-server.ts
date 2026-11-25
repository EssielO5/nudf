import {
  AuthMeResponseSchema,
  type AuthUser,
} from "@nudf/shared-types";
import { apiErrorFrom } from "@/lib/api-error";
import { API_URL } from "@/lib/api-url";
import { siteUrlFromEnv } from "@/lib/seo";

/**
 * Requêtes authentifiées lues côté serveur Next (tickets #59, #60).
 *
 * Le cookie de session Sanctum est posé sur l'hôte localhost, donc le serveur
 * Next le reçoit aussi. On le transmet à l'API avec l'origine du SPA :
 * `EnsureFrontendRequestsAreStateful` ouvre alors la session.
 */

export type SessionQuery = Record<string, string | number | undefined>;

/**
 * GET JSON authentifié. Toute réponse non 2xx lève l'erreur API uniforme ;
 * l'appelant décide de la page d'erreur. Sans cookie, la requête ne part pas
 * et l'erreur est explicite : une page privée ne doit jamais lire l'API avec
 * les droits d'un autre visiteur.
 */
export async function getSessionJson(
  path: string,
  params?: SessionQuery,
): Promise<unknown> {
  const { cookies } = await import("next/headers");
  const cookieHeader = (await cookies()).toString();

  if (cookieHeader === "") {
    throw new Error("Session absente.");
  }

  const url = new URL(path, API_URL);

  for (const [key, value] of Object.entries(params ?? {})) {
    if (value !== undefined && value !== "") {
      url.searchParams.set(key, String(value));
    }
  }

  const response = await fetch(url, {
    cache: "no-store",
    headers: {
      Accept: "application/json",
      Cookie: cookieHeader,
      Origin: new URL(siteUrlFromEnv()).origin,
    },
  });
  const data: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    throw apiErrorFrom(response, data);
  }

  return data;
}

/**
 * Session courante lue côté serveur Next (ticket #59).
 *
 * Toute erreur est traitée comme « non connecté » (fail closed) : une page
 * privée ne s'affiche jamais sur une réponse ambiguë.
 */
export async function getSessionUser(): Promise<AuthUser | null> {
  const { cookies } = await import("next/headers");
  const cookieHeader = (await cookies()).toString();

  if (cookieHeader === "") {
    return null;
  }

  try {
    const parsed = AuthMeResponseSchema.safeParse(
      await getSessionJson("/api/v1/auth/me"),
    );

    return parsed.success ? parsed.data.user : null;
  } catch {
    // API indisponible : la page privée ne s'affiche pas, le visiteur est
    // traité comme non connecté plutôt que de recevoir une erreur interne.
    return null;
  }
}
