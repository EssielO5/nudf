import {
  RestaurateurDishResponseSchema,
  RestaurateurVerifyResponseSchema,
  type RestaurateurDishResponse,
  type RestaurateurVerifyResponse,
} from "@nudf/shared-types";
import { apiErrorFrom } from "@/lib/api-client";

/**
 * Appels d'écriture de l'écran restaurateur (#34).
 *
 * Les URLs viennent de la lecture signée : elles portent la même signature et
 * la même expiration que le lien (ADR-010). Aucune URL d'action n'est
 * reconstruite côté navigateur.
 */
async function send(
  url: string,
  method: "POST" | "PATCH",
): Promise<unknown> {
  const response = await fetch(url, {
    method,
    headers: { Accept: "application/json" },
  });
  const data: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    throw apiErrorFrom(response, data);
  }

  return data;
}

/** Confirme le menu du jour (`POST /api/v1/r/verify/{slug}`). */
export async function confirmMenu(
  verifyUrl: string,
): Promise<RestaurateurVerifyResponse> {
  return RestaurateurVerifyResponseSchema.parse(await send(verifyUrl, "POST"));
}

/** Bascule la disponibilité d'un plat (`PATCH .../dishes/{dish}`). */
export async function toggleDishAvailability(
  toggleUrl: string,
): Promise<RestaurateurDishResponse> {
  return RestaurateurDishResponseSchema.parse(
    await send(toggleUrl, "PATCH"),
  );
}
