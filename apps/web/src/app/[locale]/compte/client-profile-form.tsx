"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import type { AuthUser } from "@nudf/shared-types";
import { AuthField } from "@/components/auth/auth-field";
import { Button } from "@/components/ui/button";
import { updateClientProfile } from "@/lib/account-client";
import { authErrorMessage, fieldErrors } from "@/lib/auth-client";
import { normalizePhoneInput } from "@/lib/order-client";

interface ClientProfileFormProps {
  user: AuthUser;
}

/**
 * Préférences du compte client (ticket #74).
 *
 * Changer l'email ou le téléphone exige le mot de passe actuel : le serveur
 * refuse sans lui, le formulaire le demande avant l'envoi. Le nom et la
 * langue restent modifiables sans mot de passe.
 */
export function ClientProfileForm({
  user,
}: ClientProfileFormProps): React.JSX.Element {
  const t = useTranslations("Account");
  const router = useRouter();
  const [name, setName] = useState(user.name);
  const [email, setEmail] = useState(user.email ?? "");
  const [phone, setPhone] = useState(user.phone ?? "");
  const [language, setLanguage] = useState(user.locale);
  const [baseline, setBaseline] = useState({
    email: user.email,
    phone: user.phone,
  });
  const [currentPassword, setCurrentPassword] = useState("");
  const [pending, setPending] = useState(false);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string[]>>({});

  async function handleSubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (pending) {
      return;
    }

    const nextEmail = email.trim() === "" ? null : email.trim();
    const nextPhone = phone.trim() === "" ? null : normalizePhoneInput(phone);
    const identifierChanged =
      nextEmail !== baseline.email || nextPhone !== baseline.phone;

    if (identifierChanged && currentPassword === "") {
      setFields({
        current_password: [t("current_password_required")],
      });
      setError(t("current_password_required"));
      return;
    }

    setPending(true);
    setSaved(false);
    setError(null);
    setFields({});

    try {
      const updated = await updateClientProfile({
        name: name.trim(),
        email: nextEmail,
        phone: nextPhone,
        locale: language,
        ...(currentPassword === "" ? {} : { current_password: currentPassword }),
      });

      setName(updated.name);
      setEmail(updated.email ?? "");
      setPhone(updated.phone ?? "");
      setLanguage(updated.locale);
      setBaseline({ email: updated.email, phone: updated.phone });
      setSaved(true);
      setCurrentPassword("");
      router.refresh();
    } catch (caught) {
      setFields(fieldErrors(caught));
      setError(authErrorMessage(caught, t("profile_error")));
    } finally {
      setPending(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-4" noValidate>
      <AuthField
        id="account-name"
        label={t("name_label")}
        name="name"
        type="text"
        autoComplete="name"
        required
        minLength={2}
        maxLength={120}
        value={name}
        onChange={(event) => setName(event.target.value)}
        errors={fields.name}
      />
      <AuthField
        id="account-email"
        label={t("email_label")}
        hint={t("identifier_hint")}
        name="email"
        type="email"
        autoComplete="email"
        inputMode="email"
        autoCapitalize="none"
        spellCheck={false}
        maxLength={254}
        value={email}
        onChange={(event) => setEmail(event.target.value)}
        errors={fields.email}
      />
      {user.email === null ? (
        <p className="text-xs leading-relaxed text-muted-foreground">
          {t("email_reset_hint")}
        </p>
      ) : null}
      <AuthField
        id="account-phone"
        label={t("phone_label")}
        hint={t("phone_hint")}
        name="phone"
        type="tel"
        autoComplete="tel"
        inputMode="tel"
        maxLength={20}
        value={phone}
        onChange={(event) => setPhone(event.target.value)}
        errors={fields.phone}
      />
      <div>
        <label
          htmlFor="account-locale"
          className="mb-1 block text-sm font-semibold text-foreground"
        >
          {t("locale_label")}
        </label>
        <select
          id="account-locale"
          name="locale"
          value={language}
          onChange={(event) =>
            setLanguage(event.target.value === "en" ? "en" : "fr")
          }
          className="min-h-11 w-full border border-input bg-background px-3 text-base text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        >
          <option value="fr">{t("locale_fr")}</option>
          <option value="en">{t("locale_en")}</option>
        </select>
      </div>
      <AuthField
        id="account-current-password"
        label={t("current_password_label")}
        hint={t("current_password_hint")}
        name="current_password"
        type="password"
        autoComplete="current-password"
        value={currentPassword}
        onChange={(event) => setCurrentPassword(event.target.value)}
        errors={fields.current_password}
      />

      {error === null ? null : (
        <p
          role="alert"
          data-testid="account-error"
          className="border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
        >
          {error}
        </p>
      )}

      {saved ? (
        <p
          role="status"
          data-testid="account-saved"
          className="border border-primary/40 bg-primary/5 p-3 text-sm"
        >
          {t("saved")}
        </p>
      ) : null}

      <Button type="submit" size="lg" disabled={pending} className="w-full">
        {pending ? t("saving") : t("save")}
      </Button>
    </form>
  );
}
