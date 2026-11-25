"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";
import { authErrorMessage, logout } from "@/lib/auth-client";

/**
 * Déconnexion (ticket #59).
 *
 * L'API invalide la session et révoque le token courant ; le web revient à
 * la page de connexion et rafraîchit le rendu serveur.
 */
export function LogoutButton(): React.JSX.Element {
  const t = useTranslations("Auth");
  const locale = useLocale();
  const router = useRouter();
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function handleClick(): Promise<void> {
    if (pending) {
      return;
    }

    setPending(true);
    setError(null);

    try {
      await logout();
      router.push(`/${locale}/auth/login`);
      router.refresh();
    } catch (caught) {
      setError(authErrorMessage(caught, t("error_generic")));
      setPending(false);
    }
  }

  return (
    <div className="flex flex-col gap-2">
      <Button
        type="button"
        variant="outline"
        size="lg"
        disabled={pending}
        onClick={handleClick}
      >
        {pending ? t("logout_pending") : t("logout")}
      </Button>
      {error === null ? null : (
        <p role="alert" data-testid="auth-error" className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}
