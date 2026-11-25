"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { authErrorMessage, resendVerification } from "@/lib/auth-client";

interface ResendVerificationProps {
  loggedIn: boolean;
}

/**
 * Renvoi de l'email de vérification (ticket #59).
 *
 * La cible est limitée à 10 requêtes par minute côté API. Le bouton est
 * désactivé pendant l'appel et un 429 affiche le délai d'attente.
 */
export function ResendVerification({
  loggedIn,
}: ResendVerificationProps): React.JSX.Element {
  const t = useTranslations("Auth");
  const [pending, setPending] = useState(false);
  const [sent, setSent] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handleClick(): Promise<void> {
    if (pending) {
      return;
    }

    setPending(true);
    setError(null);

    try {
      await resendVerification();
      setSent(true);
    } catch (caught) {
      setError(authErrorMessage(caught, t("error_generic")));
    } finally {
      setPending(false);
    }
  }

  if (!loggedIn) {
    return (
      <p className="text-sm leading-relaxed text-muted-foreground">
        {t("verify_not_logged_in")}
      </p>
    );
  }

  return (
    <div className="flex flex-col gap-3">
      <Button
        type="button"
        variant="outline"
        size="lg"
        disabled={pending}
        onClick={handleClick}
        className="w-full"
      >
        {pending ? t("verify_resending") : t("verify_resend")}
      </Button>
      {sent ? (
        <p role="status" className="text-sm font-semibold text-primary">
          {t("verify_sent")}
        </p>
      ) : null}
      {error === null ? null : (
        <p role="alert" data-testid="auth-error" className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}
