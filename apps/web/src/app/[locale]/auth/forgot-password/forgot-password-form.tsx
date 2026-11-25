"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import Link from "next/link";
import { Button } from "@/components/ui/button";
import { AuthField } from "@/components/auth/auth-field";
import {
  authErrorMessage,
  fieldErrors,
  forgotPassword,
} from "@/lib/auth-client";

/**
 * Demande de réinitialisation (ticket #59).
 *
 * La confirmation est volontairement neutre : l'écran ne dit jamais si
 * l'adresse existe. Le lien part par email si le compte est connu.
 */
export function ForgotPasswordForm(): React.JSX.Element {
  const t = useTranslations("Auth");
  const locale = useLocale();
  const [email, setEmail] = useState("");
  const [pending, setPending] = useState(false);
  const [sent, setSent] = useState(false);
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
      await forgotPassword(email.trim());
      setSent(true);
    } catch (caught) {
      setFields(fieldErrors(caught));
      setError(authErrorMessage(caught, t("error_generic")));
    } finally {
      setPending(false);
    }
  }

  if (sent) {
    return (
      <div className="flex flex-col gap-4">
        <div className="border border-primary/30 bg-primary/5 p-4">
          <h2 className="font-display text-xl font-bold text-foreground">
            {t("forgot_sent_title")}
          </h2>
          <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
            {t("forgot_sent_body")}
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
        id="forgot-email"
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
        placeholder={t("email_placeholder")}
      />

      {error === null ? null : (
        <p role="alert" data-testid="auth-error" className="border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive">
          {error}
        </p>
      )}

      <Button type="submit" size="lg" disabled={pending} className="w-full">
        {pending ? t("forgot_pending") : t("forgot_submit")}
      </Button>

      <Link
        href={`/${locale}/auth/login`}
        className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline-offset-4 hover:underline"
      >
        {t("back_login")}
      </Link>
    </form>
  );
}
