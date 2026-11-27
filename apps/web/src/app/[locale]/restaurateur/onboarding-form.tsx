"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { AuthField } from "@/components/auth/auth-field";
import { Button } from "@/components/ui/button";
import { authErrorMessage, fieldErrors } from "@/lib/auth-client";
import { submitRestaurantOnboarding } from "@/lib/onboarding-client";

interface OnboardingFormProps {
  defaultPhone: string;
  defaultEmail: string;
}

interface Position {
  lat: number;
  lng: number;
}

/**
 * Formulaire de soumission d'une fiche restaurant (ticket #60).
 *
 * Le propriétaire, le slug et le statut ne partent jamais du navigateur. La
 * position est facultative et concerne le restaurant, jamais le visiteur
 * (ADR-002) : elle n'est demandée que sur action explicite.
 */
export function OnboardingForm({
  defaultPhone,
  defaultEmail,
}: OnboardingFormProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const [pending, setPending] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fields, setFields] = useState<Record<string, string[]>>({});
  const [position, setPosition] = useState<Position | null>(null);
  const [positionState, setPositionState] = useState<
    "idle" | "pending" | "error"
  >("idle");

  function locateRestaurant(): void {
    if (!("geolocation" in navigator)) {
      setPositionState("error");
      return;
    }

    setPositionState("pending");

    navigator.geolocation.getCurrentPosition(
      (result) => {
        setPosition({
          lat: Number(result.coords.latitude.toFixed(6)),
          lng: Number(result.coords.longitude.toFixed(6)),
        });
        setPositionState("idle");
      },
      () => {
        setPositionState("error");
      },
      { enableHighAccuracy: true, timeout: 10_000, maximumAge: 0 },
    );
  }

  async function handleSubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (pending) {
      return;
    }

    const data = new FormData(event.currentTarget);
    const value = (name: string): string =>
      String(data.get(name) ?? "").trim();
    const description = value("description");
    const email = value("email");
    const priceRange = value("price_range");

    setPending(true);
    setError(null);
    setFields({});

    try {
      await submitRestaurantOnboarding({
        name: value("name"),
        phone: value("phone").replace(/[\s().-]+/g, ""),
        address: value("address"),
        city: value("city"),
        cuisine_type: value("cuisine_type"),
        ...(description === "" ? {} : { description }),
        ...(email === "" ? {} : { email }),
        ...(priceRange === "" ? {} : { price_range: priceRange }),
        ...(position === null ? {} : position),
      });

      // Rechargement complet : après une création de fiche, le tableau de
      // bord doit relire l'état serveur et ses statistiques. Un simple
      // `router.refresh()` peut servir une transition RSC sans remplacer le
      // formulaire tant que le routeur n'a pas terminé sa transition.
      window.location.reload();
    } catch (caught) {
      setFields(fieldErrors(caught));
      setError(authErrorMessage(caught, t("onboarding_error")));
    } finally {
      setPending(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-4" noValidate>
      <AuthField
        id="onboarding-name"
        label={t("onboarding_name")}
        name="name"
        type="text"
        autoComplete="organization"
        required
        minLength={2}
        maxLength={180}
        errors={fields.name}
        placeholder={t("onboarding_name_placeholder")}
      />

      <div>
        <label
          htmlFor="onboarding-description"
          className="mb-1 block text-sm font-semibold text-foreground"
        >
          {t("onboarding_description")}
        </label>
        <p
          id="onboarding-description-hint"
          className="mb-1 text-xs text-muted-foreground"
        >
          {t("onboarding_description_hint")}
        </p>
        <textarea
          id="onboarding-description"
          name="description"
          rows={4}
          maxLength={2000}
          aria-describedby={
            fields.description === undefined
              ? "onboarding-description-hint"
              : "onboarding-description-hint onboarding-description-error"
          }
          aria-invalid={fields.description === undefined ? undefined : true}
          className={[
            "min-h-24 w-full border border-input bg-background px-3 py-2 text-base text-foreground",
            "placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring",
            fields.description === undefined ? "" : "border-destructive",
          ]
            .filter((part) => part !== "")
            .join(" ")}
          placeholder={t("onboarding_description_placeholder")}
        />
        {fields.description === undefined ? null : (
          <p
            id="onboarding-description-error"
            role="alert"
            className="mt-1 text-sm text-destructive"
          >
            {fields.description.join(" ")}
          </p>
        )}
      </div>

      <AuthField
        id="onboarding-phone"
        label={t("onboarding_phone")}
        hint={t("onboarding_phone_hint")}
        name="phone"
        type="tel"
        autoComplete="tel"
        inputMode="tel"
        required
        maxLength={20}
        defaultValue={defaultPhone}
        errors={fields.phone}
      />

      <AuthField
        id="onboarding-email"
        label={t("onboarding_email")}
        name="email"
        type="email"
        autoComplete="email"
        inputMode="email"
        autoCapitalize="none"
        spellCheck={false}
        maxLength={254}
        defaultValue={defaultEmail}
        errors={fields.email}
      />

      <AuthField
        id="onboarding-address"
        label={t("onboarding_address")}
        name="address"
        type="text"
        autoComplete="street-address"
        required
        minLength={5}
        maxLength={255}
        errors={fields.address}
        placeholder={t("onboarding_address_placeholder")}
      />

      <AuthField
        id="onboarding-city"
        label={t("onboarding_city")}
        name="city"
        type="text"
        autoComplete="address-level2"
        required
        minLength={2}
        maxLength={120}
        errors={fields.city}
        placeholder={t("onboarding_city_placeholder")}
      />

      <AuthField
        id="onboarding-cuisine"
        label={t("onboarding_cuisine")}
        name="cuisine_type"
        type="text"
        required
        minLength={2}
        maxLength={80}
        errors={fields.cuisine_type}
        placeholder={t("onboarding_cuisine_placeholder")}
      />

      <div>
        <label
          htmlFor="onboarding-price"
          className="mb-1 block text-sm font-semibold text-foreground"
        >
          {t("onboarding_price")}
        </label>
        <select
          id="onboarding-price"
          name="price_range"
          defaultValue=""
          className="min-h-11 w-full border border-input bg-background px-3 text-base text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        >
          <option value="">{t("onboarding_price_none")}</option>
          <option value="1">{t("onboarding_price_1")}</option>
          <option value="2">{t("onboarding_price_2")}</option>
          <option value="3">{t("onboarding_price_3")}</option>
          <option value="4">{t("onboarding_price_4")}</option>
        </select>
        {fields.price_range === undefined ? null : (
          <p role="alert" className="mt-1 text-sm text-destructive">
            {fields.price_range.join(" ")}
          </p>
        )}
      </div>

      <div className="border border-border p-3">
        <p className="text-sm font-semibold text-foreground">
          {t("onboarding_location")}
        </p>
        <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
          {t("onboarding_location_hint")}
        </p>
        {position === null ? null : (
          <p className="mt-2 text-sm font-semibold text-foreground">
            {t("onboarding_location_saved", {
              lat: position.lat,
              lng: position.lng,
            })}
          </p>
        )}
        {positionState === "error" ? (
          <p role="alert" className="mt-2 text-sm text-destructive">
            {t("onboarding_location_error")}
          </p>
        ) : null}
        <div className="mt-2 flex flex-wrap gap-2">
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            onClick={locateRestaurant}
            disabled={positionState === "pending"}
          >
            {positionState === "pending"
              ? t("onboarding_location_pending")
              : t("onboarding_location_button")}
          </Button>
          {position === null ? null : (
            <Button
              type="button"
              variant="ghost"
              className="min-h-11"
              onClick={() => {
                setPosition(null);
                setPositionState("idle");
              }}
            >
              {t("onboarding_location_remove")}
            </Button>
          )}
        </div>
        {fields.lat === undefined ? null : (
          <p role="alert" className="mt-1 text-sm text-destructive">
            {fields.lat.join(" ")}
          </p>
        )}
        {fields.lng === undefined ? null : (
          <p role="alert" className="mt-1 text-sm text-destructive">
            {fields.lng.join(" ")}
          </p>
        )}
      </div>

      {error === null ? null : (
        <p
          role="alert"
          data-testid="onboarding-error"
          className="border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
        >
          {error}
        </p>
      )}

      <Button type="submit" size="lg" disabled={pending} className="w-full">
        {pending ? t("onboarding_submitting") : t("onboarding_submit")}
      </Button>

      <p className="text-xs leading-relaxed text-muted-foreground">
        {t("onboarding_review_notice")}
      </p>
    </form>
  );
}
