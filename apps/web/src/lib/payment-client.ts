import {
  PaymentIntentResponseSchema,
  type PaymentIntentResponse,
} from "@nudf/shared-types";
import { apiErrorFrom } from "@/lib/api-error";

/**
 * Client navigateur du paiement en ligne (ticket #82, ADR-032).
 *
 * Les URLs de démarrage, de statut et de nouvelle tentative sont signées et
 * temporaires. Elles sont appelées telles quelles, sans cookie ni téléphone :
 * la signature est la preuve, et le serveur reste seul juge du statut.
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
): Promise<PaymentIntentResponse> {
  return readPaymentResponse(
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
): Promise<PaymentIntentResponse> {
  return readPaymentResponse(
    await fetch(retryUrl, {
      method: "POST",
      cache: "no-store",
      credentials: "omit",
      headers: { Accept: "application/json" },
    }),
  );
}

const PAYMENT_CONTEXT_KEY = "nudf.payment-context.v1";

export type PaymentContext = PaymentIntentResponse;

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
    window.sessionStorage.setItem(
      PAYMENT_CONTEXT_KEY,
      JSON.stringify(context),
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

    const parsed = PaymentIntentResponseSchema.safeParse(JSON.parse(raw));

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
