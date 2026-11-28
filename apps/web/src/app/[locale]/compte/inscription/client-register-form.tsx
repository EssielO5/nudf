"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import Link from "next/link";
import { Button } from "@/components/ui/button";
import { AuthField } from "@/components/auth/auth-field";
import {
  authErrorMessage,
  fieldErrors,
  registerClient,
} from "@/lib/auth-client";

/**
 * Inscription client (ticket #74, ADR-030).
 *
 * Le compte est créé en rôle `client` par le serveur. Un email ou un
 * téléphone suffit ; le formulaire refuse les deux vides avant le réseau,
 * comme l'API. La locale courante devient la préférence du compte.
 */
export function ClientRegisterForm(): React.JSX.Element {
  const t = useTranslations("Account");
  const locale = useLocale();
  const router = useRouter();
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

    const data = new FormData(event.currentTarget);
    const email = String(data.get("email") ?? "").trim();
    const phone = String(data.get("phone") ?? "").replace(/[\s().-]+/g, "");

    if (email === "" && phone === "") {
      setFields({ email: [t("identifier_required")] });
      setError(t("identifier_required"));
      return;
    }

    setPending(true);
    setError(null);
    setFields({});

    try {
      await registerClient({
        name: String(data.get("name") ?? "").trim(),
        email: email === "" ? null : email,
        phone: phone === "" ? null : phone,
        password: String(data.get("password") ?? ""),
        password_confirmation: String(data.get("password_confirmation") ?? ""),
        locale,
      });

      router.push(`/${locale}/compte`);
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
        id="client-register-name"
        label={t("name_label")}
        name="name"
        type="text"
        autoComplete="name"
        required
        minLength={2}
        maxLength={120}
        errors={fields.name}
        placeholder={t("name_placeholder")}
      />
      <AuthField
        id="client-register-email"
        label={t("email_label")}
        hint={t("identifier_hint")}
        name="email"
        type="email"
        autoComplete="email"
        inputMode="email"
        autoCapitalize="none"
        spellCheck={false}
        maxLength={254}
        errors={fields.email}
        placeholder={t("email_placeholder")}
      />
      <AuthField
        id="client-register-phone"
        label={t("phone_label")}
        hint={t("phone_hint")}
        name="phone"
        type="tel"
        autoComplete="tel"
        inputMode="tel"
        maxLength={20}
        errors={fields.phone}
        placeholder={t("phone_placeholder")}
      />
      <AuthField
        id="client-register-password"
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
        id="client-register-password-confirmation"
        label={t("password_confirm_label")}
        name="password_confirmation"
        type="password"
        autoComplete="new-password"
        required
        minLength={10}
        maxLength={255}
        errors={fields.password_confirmation}
      />

      {error === null ? null : (
        <p
          role="alert"
          data-testid="auth-error"
          className="border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
        >
          {error}
        </p>
      )}

      <Button type="submit" size="lg" disabled={pending} className="w-full">
        {pending ? t("register_pending") : t("register_submit")}
      </Button>

      <p className="text-sm text-muted-foreground">
        {t("already_account")}{" "}
        <Link
          href={`/${locale}/auth/login`}
          className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
        >
          {t("login_link")}
        </Link>
      </p>
    </form>
  );
}
