"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import Link from "next/link";
import { Button } from "@/components/ui/button";
import { AuthField } from "@/components/auth/auth-field";
import { homePathFor } from "@/lib/account-route";
import {
  authErrorMessage,
  fieldErrors,
  login,
} from "@/lib/auth-client";

/**
 * Formulaire de connexion (ticket #59).
 *
 * Le même champ accepte l'email ou le téléphone. Un 401 affiche le message
 * générique de l'API : jamais d'indice sur l'existence du compte.
 */
export function LoginForm(): React.JSX.Element {
  const t = useTranslations("Auth");
  const locale = useLocale();
  const router = useRouter();
  const [identifier, setIdentifier] = useState("");
  const [password, setPassword] = useState("");
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string[]>>({});

  async function handleSubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (pending) {
      return;
    }

    setPending(true);
    setError(null);
    setFields({});

    try {
      const session = await login(identifier.trim(), password);

      router.push(homePathFor(session.user, locale));
      router.refresh();
    } catch (caught) {
      setFields(fieldErrors(caught));
      setError(authErrorMessage(caught, t("error_generic")));
    } finally {
      setPending(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-4" noValidate>
      <AuthField
        id="login-identifier"
        label={t("identifier_label")}
        hint={t("identifier_hint")}
        name="identifier"
        type="text"
        autoComplete="username"
        inputMode="email"
        autoCapitalize="none"
        spellCheck={false}
        required
        value={identifier}
        onChange={(event) => setIdentifier(event.target.value)}
        errors={fields.identifier}
        placeholder={t("identifier_placeholder")}
      />
      <AuthField
        id="login-password"
        label={t("password_label")}
        name="password"
        type="password"
        autoComplete="current-password"
        required
        value={password}
        onChange={(event) => setPassword(event.target.value)}
        errors={fields.password}
      />

      {error === null ? null : (
        <p role="alert" data-testid="auth-error" className="border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">
          {error}
        </p>
      )}

      <Button type="submit" size="lg" disabled={pending} className="w-full">
        {pending ? t("login_pending") : t("login_submit")}
      </Button>

      <div className="flex flex-col gap-2 text-sm">
        <Link
          href={`/${locale}/auth/forgot-password`}
          className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
        >
          {t("forgot_link")}
        </Link>
        <p className="text-muted-foreground">
          {t("no_account")}{" "}
          <Link
            href={`/${locale}/auth/register`}
            className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
          >
            {t("register_link")}
          </Link>
        </p>
        <p className="text-muted-foreground">
          <Link
            href={`/${locale}/compte/inscription`}
            className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
          >
            {t("client_register_link")}
          </Link>
        </p>
      </div>
    </form>
  );
}
