import type { PlaceOrderPayload } from "@nudf/shared-types";

/**
 * Mémoire d'une tentative de commande dans l'onglet courant (ADR-028, #72).
 *
 * La clé d'idempotence doit survivre à un rechargement après une panne réseau :
 * sans elle, une réponse perdue suivie d'une nouvelle tentative créerait une
 * seconde commande. Le stockage ne contient qu'une empreinte hachée du payload
 * (sans la clé) et la clé opaque ; aucune PII n'est écrite en clair.
 */

const STORAGE_KEY = "nudf.checkout-attempt.v1";

interface StoredAttempt {
  fingerprint: string;
  key: string;
}

function browserStorage(): Storage | null {
  if (typeof window === "undefined") {
    return null;
  }

  try {
    return window.sessionStorage;
  } catch {
    return null;
  }
}

function read(storage: Storage | null): StoredAttempt | null {
  if (storage === null) {
    return null;
  }

  try {
    const raw = storage.getItem(STORAGE_KEY);

    if (raw === null) {
      return null;
    }

    const parsed: unknown = JSON.parse(raw);

    if (typeof parsed !== "object" || parsed === null) {
      return null;
    }

    const candidate = parsed as Record<string, unknown>;

    return typeof candidate.fingerprint === "string" &&
      typeof candidate.key === "string"
      ? { fingerprint: candidate.fingerprint, key: candidate.key }
      : null;
  } catch {
    return null;
  }
}

/** Repli déterministe quand `crypto.subtle` n'est pas disponible. */
function fallbackFingerprint(value: string): string {
  let first = 0x811c9dc5;
  let second = 0x9e3779b9;

  for (let index = 0; index < value.length; index += 1) {
    const code = value.charCodeAt(index);
    first = Math.imul(first ^ code, 0x01000193) >>> 0;
    second = Math.imul(second ^ code, 0x85ebca6b) >>> 0;
  }

  return `fnv1a-${first.toString(16).padStart(8, "0")}${second
    .toString(16)
    .padStart(8, "0")}`;
}

/**
 * Empreinte stable et non réversible de la commande, sans la clé.
 *
 * `crypto.subtle` est préféré en HTTPS. Le repli ne sert qu'aux contextes qui
 * n'exposent pas WebCrypto : il ne conserve aucune PII et suffit à détecter un
 * changement de payload, pas à protéger un secret.
 */
async function hashFingerprint(value: string): Promise<string> {
  const subtle = globalThis.crypto?.subtle;

  if (subtle !== undefined) {
    try {
      const digest = await subtle.digest(
        "SHA-256",
        new TextEncoder().encode(value),
      );

      return Array.from(new Uint8Array(digest), (byte) =>
        byte.toString(16).padStart(2, "0"),
      ).join("");
    } catch {
      // Algorithme indisponible : le repli reste déterministe et sans PII.
    }
  }

  return fallbackFingerprint(value);
}

/**
 * Empreinte stable de la commande, sans la clé d'idempotence.
 *
 * Les clés sont écrites dans un ordre fixe et les lignes gardent l'ordre du
 * panier : deux soumissions identiques produisent la même empreinte. Le
 * résultat est un digest, jamais le JSON qui contient nom, téléphone, adresse
 * et note.
 */
export async function checkoutFingerprint(
  payload: Omit<PlaceOrderPayload, "idempotency_key">,
): Promise<string> {
  return hashFingerprint(
    JSON.stringify({
      restaurant_id: payload.restaurant_id,
      fulfillment_type: payload.fulfillment_type,
      customer_name: payload.customer_name,
      customer_phone: payload.customer_phone,
      delivery_address: payload.delivery_address,
      delivery_notes: payload.delivery_notes,
      payment_method: payload.payment_method,
      items: payload.items.map((item) => ({
        dish_id: item.dish_id,
        quantity: item.quantity,
        unit_price: item.unit_price ?? null,
      })),
    }),
  );
}

/** Rend la clé de la tentative identique, ou en crée et mémorise une nouvelle. */
export function checkoutAttemptKey(
  fingerprint: string,
  create: () => string,
  storage: Storage | null = browserStorage(),
): string {
  const existing = read(storage);

  if (existing !== null && existing.fingerprint === fingerprint) {
    return existing.key;
  }

  const key = create();

  if (storage !== null) {
    try {
      storage.setItem(STORAGE_KEY, JSON.stringify({ fingerprint, key }));
    } catch {
      // Quota ou mode privé : la clé reste en mémoire pour cette tentative.
    }
  }

  return key;
}

export function clearCheckoutAttempt(
  storage: Storage | null = browserStorage(),
): void {
  if (storage === null) {
    return;
  }

  try {
    storage.removeItem(STORAGE_KEY);
  } catch {
    // Rien à effacer si le stockage est indisponible.
  }
}
