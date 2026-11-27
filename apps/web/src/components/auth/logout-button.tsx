"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";
import { authErrorMessage, logout } from "@/lib/auth-client";
import { clearPrivateCaches } from "@/lib/private-cache";

/**
 * Déconnexion (ticket #59, purge des caches #74).
 *
 * L'API invalide la session et révoque le token courant. Le web supprime
 * ensuite les caches Workbox qui pourraient contenir le profil ou les
 * commandes, puis recharge complètement la page de connexion pour vider aussi
 * le cache routeur de Next.
 */
export function LogoutButton(): React.JSX.Element {
  const t = useTranslations("Auth");
  const locale = useLocale();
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
      await clearPrivateCaches();
      window.location.replace(`/${locale}/auth/login`);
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
