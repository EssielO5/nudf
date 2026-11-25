"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import Link from "next/link";
import { Button } from "@/components/ui/button";
import { AuthField } from "@/components/auth/auth-field";
import {
  authErrorMessage,
  fieldErrors,
  resetPassword,
} from "@/lib/auth-client";

interface ResetPasswordFormProps {
  token: string;
  email: string;
}

/**
 * Choix du nouveau mot de passe (ticket #59).
 *
 * Le jeton vient du lien email. Le formulaire ne dit jamais si le compte
 * existe : un jeton invalide et un email inconnu donnent le même message.
 */
export function ResetPasswordForm({
  token,
  email: initialEmail,
}: ResetPasswordFormProps): React.JSX.Element {
  const t = useTranslations("Auth");
  const locale = useLocale();
  const [email, setEmail] = useState(initialEmail);
  const [pending, setPending] = useState(false);
  const [done, setDone] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string[]>>({});

  async function handleSubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (pending) {
      return;
    }

    const data = new FormData(event.currentTarget);

    setPending(true);
    setError(null);
    setFields({});

    try {
      await resetPassword({
        token,
        email: email.trim(),
        password: String(data.get("password") ?? ""),
        password_confirmation: String(data.get("password_confirmation") ?? ""),
      });
      setDone(true);
    } catch (caught) {
      setFields(fieldErrors(caught));
      setError(authErrorMessage(caught, t("error_generic")));
    } finally {
      setPending(false);
    }
  }

  if (token === "") {
    return (
      <div className="flex flex-col gap-4">
        <div className="border border-destructive/40 bg-destructive/10 p-4">
          <h2 className="font-display text-xl font-bold text-foreground">
            {t("reset_invalid_title")}
          </h2>
          <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
            {t("reset_invalid_body")}
          </p>
        </div>
        <Link
          href={`/${locale}/auth/forgot-password`}
          className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
        >
          {t("reset_request_link")}
        </Link>
      </div>
    );
  }

  if (done) {
    return (
      <div className="flex flex-col gap-4">
        <div className="border border-primary/30 bg-primary/5 p-4">
          <h2 className="font-display text-xl font-bold text-foreground">
            {t("reset_done_title")}
          </h2>
          <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
            {t("reset_done_body")}
          </p>
        </div>
        <Link
          href={`/${locale}/auth/login`}
          className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
        >
          {t("back_login")}
        </Link>
      </div>
    );
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-4" noValidate>
      <AuthField
        id="reset-email"
        label={t("email_label")}
        name="email"
        type="email"
        autoComplete="email"
        inputMode="email"
        autoCapitalize="none"
        spellCheck={false}
        required
        maxLength={254}
        value={email}
        onChange={(event) => setEmail(event.target.value)}
        errors={fields.email}
      />
      <AuthField
        id="reset-password"
        label={t("password_label")}
        hint={t("password_hint")}
        name="password"
        type="password"
        autoComplete="new-password"
        required
        minLength={10}
        maxLength={255}
        errors={fields.password}
      />
      <AuthField
        id="reset-password-confirmation"
        label={t("password_confirm_label")}
        name="password_confirmation"
        type="password"
        autoComplete="new-password"
        required
        minLength={10}
        maxLength={255}
      />

      {error === null ? null : (
        <p role="alert" data-testid="auth-error" className="border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">
          {error}
        </p>
      )}

      <Button type="submit" size="lg" disabled={pending} className="w-full">
        {pending ? t("reset_pending") : t("reset_submit")}
      </Button>

      <Link
        href={`/${locale}/auth/forgot-password`}
        className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline-offset-4 hover:underline"
      >
        {t("reset_request_link")}
      </Link>
    </form>
  );
}
