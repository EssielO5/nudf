import {
  PaymentIntentResponseSchema,
  PaymentStatusOrderSchema,
  PaymentStatusPaymentSchema,
  PaymentStatusResponseSchema,
  type PaymentIntentResponse,
  type PaymentStatusResponse,
} from "@nudf/shared-types";
import { z } from "zod";
import { apiErrorFrom } from "@/lib/api-error";

/**
 * Client navigateur du paiement en ligne (ticket #82, ADR-032).
 *
 * Les URLs de démarrage, de statut et de nouvelle tentative sont signées et
 * temporaires. Elles sont appelées telles quelles, sans cookie ni téléphone :
 * la signature est la preuve, et le serveur reste seul juge du statut.
 *
 * Le statut et la relance ne renvoient qu'une commande minimale (revue #83) :
 * les URLs déjà reçues sont conservées dans le contexte, et seule une
 * nouvelle tentative apporte ses propres liens signés.
 */

async function readPaymentResponse(
  response: Response,
): Promise<PaymentIntentResponse> {
  const data: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    throw apiErrorFrom(response, data);
  }

  return PaymentIntentResponseSchema.parse(data);
}

async function readPaymentStatusResponse(
  response: Response,
): Promise<PaymentStatusResponse> {
  const data: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    throw apiErrorFrom(response, data);
  }

  return PaymentStatusResponseSchema.parse(data);
}

export async function startOrderPayment(
  startUrl: string,
): Promise<PaymentIntentResponse> {
  return readPaymentResponse(
    await fetch(startUrl, {
      method: "POST",
      cache: "no-store",
      credentials: "omit",
      headers: { Accept: "application/json" },
    }),
  );
}

export async function refreshPaymentStatus(
  statusUrl: string,
): Promise<PaymentStatusResponse> {
  return readPaymentStatusResponse(
    await fetch(statusUrl, {
      method: "GET",
      cache: "no-store",
      credentials: "omit",
      headers: { Accept: "application/json" },
    }),
  );
}

export async function retryPayment(
  retryUrl: string,
): Promise<PaymentStatusResponse> {
  return readPaymentStatusResponse(
    await fetch(retryUrl, {
      method: "POST",
      cache: "no-store",
      credentials: "omit",
      headers: { Accept: "application/json" },
    }),
  );
}

const PAYMENT_CONTEXT_KEY = "nudf.payment-context.v1";

/**
 * Contexte stocké dans l'onglet courant. Les URLs de suivi et de relance
 * restent obligatoires : un statut minimal ne les renvoie pas, il ne doit
 * jamais les effacer.
 */
const PaymentContextSchema = z.object({
  order: PaymentStatusOrderSchema,
  payment: PaymentStatusPaymentSchema.extend({
    status_url: z.string(),
    retry_url: z.string(),
  }),
});

export type PaymentContext = z.infer<typeof PaymentContextSchema>;

/**
 * Fusionne une réponse de statut ou de relance avec le contexte courant.
 * Une réponse de statut ne porte pas de liens : on garde ceux déjà reçus.
 * Une relance porte les liens de la nouvelle tentative : ils remplacent.
 */
export function mergePaymentContext(
  current: PaymentContext,
  next: PaymentStatusResponse,
): PaymentContext {
  return {
    order: next.order,
    payment: {
      ...next.payment,
      status_url: next.payment.status_url ?? current.payment.status_url,
      retry_url: next.payment.retry_url ?? current.payment.retry_url,
    },
  };
}

/**
 * Garde le contexte de paiement dans l'onglet courant, le temps du retour
 * FedaPay. Aucun cookie serveur, aucun téléphone : seuls la commande et les
 * URLs signées déjà reçues sont conservées.
 */
export function rememberPaymentContext(context: PaymentContext): void {
  if (typeof window === "undefined") {
    return;
  }

  try {
    const parsed = PaymentContextSchema.safeParse(context);

    if (!parsed.success) {
      return;
    }

    window.sessionStorage.setItem(
      PAYMENT_CONTEXT_KEY,
      JSON.stringify(parsed.data),
    );
  } catch {
    // Mode privé ou quota : la page de retour peut encore demander la
    // référence et le téléphone.
  }
}

export function recallPaymentContext(): PaymentContext | null {
  if (typeof window === "undefined") {
    return null;
  }

  try {
    const raw = window.sessionStorage.getItem(PAYMENT_CONTEXT_KEY);

    if (raw === null) {
      return null;
    }

    const parsed = PaymentContextSchema.safeParse(JSON.parse(raw));

    return parsed.success ? parsed.data : null;
  } catch {
    return null;
  }
}

export function clearPaymentContext(): void {
  if (typeof window === "undefined") {
    return;
  }

  try {
    window.sessionStorage.removeItem(PAYMENT_CONTEXT_KEY);
  } catch {
    // Rien à faire : la valeur expirera avec l'onglet.
  }
}
