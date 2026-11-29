import {
  CancelGuestOrderPayloadSchema,
  OrderResponseSchema,
  PlaceOrderPayloadSchema,
  TrackOrderPayloadSchema,
  type CancelGuestOrderPayload,
  type Order,
  type PaymentStatusOrder,
  type PaymentSummary,
  type PlaceOrderPayload,
  type TrackOrderPayload,
} from "@nudf/shared-types";
import { ApiClientError, apiErrorFrom } from "@/lib/api-error";
import { API_URL } from "@/lib/api-url";
import { sessionWrite } from "@/lib/session-client";

/**
 * Client navigateur des commandes invitées (ticket #72, ADR-028).
 *
 * Les routes publiques sont stateless : aucun cookie ni jeton CSRF. Le corps
 * est validé par le schéma partagé avant le réseau, puis la réponse par le
 * même contrat que le serveur.
 */

async function postJson(path: string, body: unknown): Promise<unknown> {
  const response = await fetch(`${API_URL}/api/v1${path}`, {
    method: "POST",
    cache: "no-store",
    credentials: "omit",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
    },
    body: JSON.stringify(body),
  });
  const data: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    throw apiErrorFrom(response, data);
  }

  return data;
}

export async function placeOrder(payload: PlaceOrderPayload): Promise<Order> {
  const parsed = PlaceOrderPayloadSchema.parse(payload);

  return OrderResponseSchema.parse(await postJson("/orders", parsed)).order;
}

/**
 * Commande liée au compte client (ticket #74). Même contrat que la commande
 * invitée, mais la session Sanctum est envoyée : l'API pose `client_id` à
 * partir du compte, jamais depuis la charge utile.
 */
export async function placeClientOrder(
  payload: PlaceOrderPayload,
): Promise<Order> {
  const parsed = PlaceOrderPayloadSchema.parse(payload);

  return OrderResponseSchema.parse(
    await sessionWrite("/api/v1/client/orders", "POST", parsed),
  ).order;
}

export async function trackOrder(payload: TrackOrderPayload): Promise<Order> {
  const parsed = TrackOrderPayloadSchema.parse(payload);

  return OrderResponseSchema.parse(await postJson("/orders/track", parsed))
    .order;
}

/** Annule une commande invitée avant l'acceptation du restaurant (#73). */
export async function cancelOrder(
  payload: CancelGuestOrderPayload,
): Promise<Order> {
  const parsed = CancelGuestOrderPayloadSchema.parse(payload);

  return OrderResponseSchema.parse(await postJson("/orders/cancel", parsed))
    .order;
}

/** Normalise un téléphone comme le serveur, avant la validation du schéma. */
export function normalizePhoneInput(value: string): string {
  const compact = value.trim().replace(/[\s().-]+/g, "");

  return compact.startsWith("00") ? `+${compact.slice(2)}` : compact;
}

/**
 * Clé d'idempotence opaque pour une tentative de commande.
 *
 * `crypto.randomUUID` est disponible dans tous les navigateurs ciblés ; le
 * repli garde une longueur suffisante pour la validation serveur.
 */
export function newIdempotencyKey(): string {
  if (typeof crypto !== "undefined" && "randomUUID" in crypto) {
    return crypto.randomUUID();
  }

  return `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}-${Math.random().toString(36).slice(2)}`;
}

/** Message affichable sans détail interne pour une erreur de commande. */
export function orderErrorMessage(error: unknown, fallback: string): string {
  if (error instanceof ApiClientError) {
    if (error.status === 429) {
      return "Trop de tentatives. Réessayez dans une minute.";
    }

    return error.message;
  }

  return fallback;
}

const LAST_ORDER_KEY = "nudf.last-order.v1";

/** Garde la confirmation dans l'onglet courant, sans cookie ni PII serveur. */
export function rememberOrder(order: Order): void {
  if (typeof window === "undefined") {
    return;
  }

  try {
    window.sessionStorage.setItem(LAST_ORDER_KEY, JSON.stringify(order));
  } catch {
    // Mode privé ou quota : la confirmation reste affichable depuis la page.
  }
}

/**
 * Met à jour la commande complète déjà gardée dans l'onglet avec le statut
 * minimal et le résumé de paiement reçus après le retour FedaPay.
 *
 * La réponse de paiement ne contient volontairement plus les données
 * personnelles : on ne remplace que les champs de suivi, sans reconstruire une
 * commande à partir d'une charge partielle.
 */
export function rememberOrderPaymentStatus(
  order: PaymentStatusOrder,
  payment: PaymentSummary,
): void {
  const current = recallOrder(order.reference);

  if (current === null) {
    return;
  }

  rememberOrder({
    ...current,
    status: order.status,
    payment_status: order.payment_status,
    paid_at: order.paid_at,
    payment: {
      reference: payment.reference,
      status: payment.status,
      amount: payment.amount,
      currency: payment.currency,
      expires_at: payment.expires_at,
      paid_at: payment.paid_at,
      refund_required: payment.refund_required,
    },
  });
}

/** Relit la confirmation de l'onglet si la référence correspond. */
export function recallOrder(reference: string): Order | null {
  if (typeof window === "undefined") {
    return null;
  }

  try {
    const raw = window.sessionStorage.getItem(LAST_ORDER_KEY);

    if (raw === null) {
      return null;
    }

    const parsed = OrderResponseSchema.safeParse({ order: JSON.parse(raw) });

    if (!parsed.success || parsed.data.order.reference !== reference) {
      return null;
    }

    return parsed.data.order;
  } catch {
    return null;
  }
}
