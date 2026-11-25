/**
 * Lecture des emails de test dans Mailhog (ticket #59).
 *
 * L'API locale envoie via SMTP vers Mailhog (docker-compose). Les scénarios
 * E2E d'inscription y récupèrent le lien signé réel, plutôt que de fabriquer
 * une URL que l'API refuserait.
 */
export const MAILHOG_URL = process.env.MAILHOG_URL ?? "http://localhost:8025";

interface MailhogAddress {
  Address?: string;
}

interface MailhogMessage {
  To?: MailhogAddress[];
  Raw?: {
    To?: string[];
  };
  Content?: {
    Headers?: Record<string, string[]>;
    Body?: string;
  };
}

interface MailhogResponse {
  items?: MailhogMessage[];
}

/** Destinataires d'un message, selon les formes renvoyées par Mailhog. */
function recipientsOf(message: MailhogMessage): string[] {
  return [
    ...(message.To ?? []).map((address) => address.Address ?? ""),
    ...(message.Raw?.To ?? []),
    ...(message.Content?.Headers?.To ?? []),
  ].map((address) => address.trim().toLowerCase());
}

/** Décode le quoted-printable et les entités HTML d'un corps Mailhog. */
export function decodeMailBody(body: string): string {
  return body
    .replace(/=\r?\n/g, "")
    .replace(/=([0-9A-Fa-f]{2})/g, (_match, hex: string) =>
      String.fromCharCode(Number.parseInt(hex, 16)),
    )
    .replace(/&amp;/g, "&")
    .replace(/&#39;/g, "'")
    .replace(/&quot;/g, '"');
}

function verificationUrlFrom(body: string): string | null {
  const match = body.match(
    /https?:\/\/[^\s"'<>]+\/api\/v1\/auth\/email\/verify\/[^\s"'<>]+/,
  );

  return match?.[0] ?? null;
}

/**
 * Attend l'email de vérification d'une adresse et renvoie son lien API.
 * Mailhog reçoit l'email de façon asynchrone : on interroge jusqu'à 20 s.
 */
export async function verificationLinkFor(email: string): Promise<string> {
  const deadline = Date.now() + 20_000;
  let lastError = "";

  while (Date.now() < deadline) {
    const response = await fetch(`${MAILHOG_URL}/api/v2/messages`);

    if (!response.ok) {
      lastError = `Mailhog a répondu ${response.status}.`;
    } else {
      const data = (await response.json()) as MailhogResponse;

      for (const message of data.items ?? []) {
        const recipients = recipientsOf(message);

        if (!recipients.includes(email.trim().toLowerCase())) {
          continue;
        }

        const url = verificationUrlFrom(
          decodeMailBody(message.Content?.Body ?? ""),
        );

        if (url !== null) {
          return url;
        }

        lastError = "Email trouvé, mais sans lien de vérification lisible.";
      }
    }

    await new Promise((resolve) => setTimeout(resolve, 500));
  }

  throw new Error(
    `Aucun lien de vérification reçu pour ${email}. ${lastError}`,
  );
}
