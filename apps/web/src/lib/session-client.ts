import { apiErrorFrom } from "@/lib/api-error";
import { API_URL } from "@/lib/api-url";

/**
 * Requêtes authentifiées du SPA (tickets #59, #60).
 *
 * Sanctum stateful : le cookie CSRF est obtenu une fois via
 * `/sanctum/csrf-cookie`, puis renvoyé dans `X-XSRF-TOKEN`. Toutes les
 * requêtes portent `credentials: "include"` pour que la session et le cookie
 * CSRF traversent l'origine API (localhost:8000 -> web localhost:3000).
 *
 * Point unique partagé par l'authentification, l'onboarding et le
 * back-office : aucun formulaire ne réimplémente la poignée de main CSRF.
 */

const CSRF_COOKIE = "XSRF-TOKEN";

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

async function sessionFetch(
  path: string,
  init: RequestInit,
  retryOnCsrf = true,
): Promise<Response> {
  await ensureCsrfCookie();

  const token = readCookie(CSRF_COOKIE);
  const response = await fetch(`${API_URL}${path}`, {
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

    return sessionFetch(path, init, false);
  }

  return response;
}

/** Écriture JSON authentifiée, avec l'enveloppe d'erreur uniforme. */
export async function sessionWrite(
  path: string,
  method: "POST" | "PUT" | "PATCH" | "DELETE",
  body: Record<string, unknown> | null,
): Promise<unknown> {
  const response = await sessionFetch(path, {
    method,
    ...(body === null ? {} : { body: JSON.stringify(body) }),
  });
  const data = await response.json().catch(() => null);

  if (!response.ok) {
    throw apiErrorFrom(response, data);
  }

  return data;
}
