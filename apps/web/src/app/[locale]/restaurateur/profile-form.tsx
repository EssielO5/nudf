"use client";

import { useState } from "react";
import { useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import {
  OpeningHoursPayloadSchema,
  type RestaurantProfile,
} from "@nudf/shared-types";
import { AuthField } from "@/components/auth/auth-field";
import { Button } from "@/components/ui/button";
import { authErrorMessage, fieldErrors } from "@/lib/auth-client";
import {
  deliveryFeeCentimesFromInput,
  formatDeliveryFeeInput,
} from "@/lib/format";
import {
  WEEK_DAYS,
  editableHoursFrom,
  openingHoursPayload,
  type EditableHours,
  type WeekDay,
} from "@/lib/opening-hours";
import { updateRestaurantProfile } from "@/lib/profile-client";

interface ProfileFormProps {
  restaurant: RestaurantProfile;
}

interface Position {
  lat: number;
  lng: number;
}

function positionFrom(restaurant: RestaurantProfile): Position | null {
  return restaurant.lat === null || restaurant.lng === null
    ? null
    : { lat: restaurant.lat, lng: restaurant.lng };
}

interface ProfileFields {
  name: string;
  description: string;
  phone: string;
  email: string;
  address: string;
  city: string;
  cuisine_type: string;
  price_range: string;
  delivery_fee: string;
}

function fieldsFrom(restaurant: RestaurantProfile): ProfileFields {
  return {
    name: restaurant.name,
    description: restaurant.description ?? "",
    phone: restaurant.phone ?? "",
    email: restaurant.email ?? "",
    address: restaurant.address ?? "",
    city: restaurant.city ?? "",
    cuisine_type: restaurant.cuisine_type ?? "",
    price_range: restaurant.price_range ?? "",
    delivery_fee: formatDeliveryFeeInput(restaurant.delivery_fee),
  };
}

/**
 * Fiche et horaires du restaurateur (ticket #61).
 *
 * Un seul formulaire contrôlé : les champs et les sept journées restent dans
 * l'état local, donc une erreur serveur ne vide jamais la saisie. Fermer une
 * journée conserve ses heures pour la rouvrir sans perte.
 */
export function ProfileForm({
  restaurant,
}: ProfileFormProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");
  const dayLabels = useTranslations("Days");
  const router = useRouter();
  const [fields, setFields] = useState<ProfileFields>(() =>
    fieldsFrom(restaurant),
  );
  const [hours, setHours] = useState<EditableHours>(() =>
    editableHoursFrom(restaurant.opening_hours),
  );
  const [position, setPosition] = useState<Position | null>(() =>
    positionFrom(restaurant),
  );
  const [positionState, setPositionState] = useState<
    "idle" | "pending" | "error"
  >("idle");
  const [pending, setPending] = useState(false);
  const [saved, setSaved] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [validation, setValidation] = useState<Record<string, string[]>>({});

  const publiclyVisible = restaurant.is_public;

  function change<K extends keyof ProfileFields>(
    key: K,
    value: ProfileFields[K],
  ): void {
    setFields((current) => ({ ...current, [key]: value }));
    setSaved(false);
  }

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
        setSaved(false);
      },
      () => {
        setPositionState("error");
      },
      { enableHighAccuracy: true, timeout: 10_000, maximumAge: 0 },
    );
  }

  function changeDay(
    day: WeekDay,
    patch: Partial<EditableHours[WeekDay]>,
  ): void {
    setHours((current) => ({
      ...current,
      [day]: { ...current[day], ...patch },
    }));
    setSaved(false);
  }

  function dayErrors(day: WeekDay): string[] {
    return [
      ...(validation[`opening_hours.${day}`] ?? []),
      ...(validation[`opening_hours.${day}.open`] ?? []),
      ...(validation[`opening_hours.${day}.close`] ?? []),
    ];
  }

  async function handleSubmit(
    event: React.FormEvent<HTMLFormElement>,
  ): Promise<void> {
    event.preventDefault();

    if (pending) {
      return;
    }

    const description = fields.description.trim();
    const email = fields.email.trim();
    const deliveryFeeCentimes = deliveryFeeCentimesFromInput(
      fields.delivery_fee,
    );
    const parsedHours = OpeningHoursPayloadSchema.safeParse(
      openingHoursPayload(hours),
    );

    setSaved(false);

    if (
      !Number.isFinite(deliveryFeeCentimes) ||
      deliveryFeeCentimes < 0 ||
      deliveryFeeCentimes > 1_000_000
    ) {
      setValidation({
        delivery_fee: [t("profile_delivery_fee_invalid")],
      });
      setError(t("profile_delivery_fee_invalid"));
      return;
    }

    if (!parsedHours.success) {
      const next: Record<string, string[]> = {};

      for (const issue of parsedHours.error.issues) {
        const key =
          issue.path.length === 0
            ? "opening_hours"
            : `opening_hours.${issue.path.join(".")}`;

        (next[key] ??= []).push(t("profile_hours_invalid"));
      }

      setValidation(next);
      setError(t("profile_hours_error"));

      return;
    }

    setPending(true);
    setError(null);
    setValidation({});

    try {
      const result = await updateRestaurantProfile({
        name: fields.name.trim(),
        description: description === "" ? null : description,
        phone: fields.phone.replace(/[\s().-]+/g, ""),
        email: email === "" ? null : email,
        address: fields.address.trim(),
        city: fields.city.trim(),
        cuisine_type: fields.cuisine_type.trim(),
        price_range: fields.price_range === "" ? null : fields.price_range,
        delivery_fee: deliveryFeeCentimes,
        lat: position?.lat ?? null,
        lng: position?.lng ?? null,
        opening_hours: parsedHours.data,
      });

      setFields(fieldsFrom(result.restaurant));
      setHours(editableHoursFrom(result.restaurant.opening_hours));
      setPosition(positionFrom(result.restaurant));
      setSaved(true);
      router.refresh();
    } catch (caught) {
      setValidation(fieldErrors(caught));
      setError(authErrorMessage(caught, t("profile_error")));
    } finally {
      setPending(false);
    }
  }

  const openingHoursErrors = validation.opening_hours ?? [];
  const positionErrors = Array.from(
    new Set([...(validation.lat ?? []), ...(validation.lng ?? [])]),
  );

  return (
    <form onSubmit={handleSubmit} className="flex flex-col gap-4" noValidate>
      <AuthField
        id="profile-name"
        label={t("onboarding_name")}
        name="name"
        type="text"
        autoComplete="organization"
        required
        minLength={2}
        maxLength={180}
        value={fields.name}
        onChange={(event) => change("name", event.target.value)}
        errors={validation.name}
        placeholder={t("onboarding_name_placeholder")}
      />

      <div>
        <label
          htmlFor="profile-description"
          className="mb-1 block text-sm font-semibold text-foreground"
        >
          {t("onboarding_description")}
        </label>
        <p
          id="profile-description-hint"
          className="mb-1 text-xs text-muted-foreground"
        >
          {t("onboarding_description_hint")}
        </p>
        <textarea
          id="profile-description"
          name="description"
          rows={4}
          maxLength={2000}
          value={fields.description}
          onChange={(event) => change("description", event.target.value)}
          aria-describedby={
            validation.description === undefined
              ? "profile-description-hint"
              : "profile-description-hint profile-description-error"
          }
          aria-invalid={validation.description === undefined ? undefined : true}
          className={[
            "min-h-24 w-full border border-input bg-background px-3 py-2 text-base text-foreground",
            "placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring",
            validation.description === undefined ? "" : "border-destructive",
          ]
            .filter((part) => part !== "")
            .join(" ")}
          placeholder={t("onboarding_description_placeholder")}
        />
        {validation.description === undefined ? null : (
          <p
            id="profile-description-error"
            role="alert"
            className="mt-1 text-sm text-destructive"
          >
            {validation.description.join(" ")}
          </p>
        )}
      </div>

      <AuthField
        id="profile-phone"
        label={t("onboarding_phone")}
        hint={t("onboarding_phone_hint")}
        name="phone"
        type="tel"
        autoComplete="tel"
        inputMode="tel"
        required
        maxLength={20}
        value={fields.phone}
        onChange={(event) => change("phone", event.target.value)}
        errors={validation.phone}
      />

      <AuthField
        id="profile-email"
        label={t("onboarding_email")}
        name="email"
        type="email"
        autoComplete="email"
        inputMode="email"
        autoCapitalize="none"
        spellCheck={false}
        maxLength={254}
        value={fields.email}
        onChange={(event) => change("email", event.target.value)}
        errors={validation.email}
      />

      <AuthField
        id="profile-address"
        label={t("onboarding_address")}
        name="address"
        type="text"
        autoComplete="street-address"
        required
        minLength={5}
        maxLength={255}
        value={fields.address}
        onChange={(event) => change("address", event.target.value)}
        errors={validation.address}
        placeholder={t("onboarding_address_placeholder")}
      />

      <div className="grid gap-4 sm:grid-cols-2">
        <AuthField
          id="profile-city"
          label={t("onboarding_city")}
          name="city"
          type="text"
          autoComplete="address-level2"
          required
          minLength={2}
          maxLength={120}
          value={fields.city}
          onChange={(event) => change("city", event.target.value)}
          errors={validation.city}
          placeholder={t("onboarding_city_placeholder")}
        />

        <AuthField
          id="profile-cuisine"
          label={t("onboarding_cuisine")}
          name="cuisine_type"
          type="text"
          required
          minLength={2}
          maxLength={80}
          value={fields.cuisine_type}
          onChange={(event) => change("cuisine_type", event.target.value)}
          errors={validation.cuisine_type}
          placeholder={t("onboarding_cuisine_placeholder")}
        />
      </div>

      <div>
        <label
          htmlFor="profile-price"
          className="mb-1 block text-sm font-semibold text-foreground"
        >
          {t("onboarding_price")}
        </label>
        <select
          id="profile-price"
          name="price_range"
          value={fields.price_range}
          onChange={(event) => change("price_range", event.target.value)}
          aria-invalid={validation.price_range === undefined ? undefined : true}
          aria-describedby={
            validation.price_range === undefined ? undefined : "profile-price-error"
          }
          className="min-h-11 w-full border border-input bg-background px-3 text-base text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        >
          <option value="">{t("onboarding_price_none")}</option>
          <option value="1">{t("onboarding_price_1")}</option>
          <option value="2">{t("onboarding_price_2")}</option>
          <option value="3">{t("onboarding_price_3")}</option>
          <option value="4">{t("onboarding_price_4")}</option>
        </select>
        {validation.price_range === undefined ? null : (
          <p
            id="profile-price-error"
            role="alert"
            className="mt-1 text-sm text-destructive"
          >
            {validation.price_range.join(" ")}
          </p>
        )}
      </div>

      <AuthField
        id="profile-delivery-fee"
        label={t("profile_delivery_fee")}
        hint={t("profile_delivery_fee_hint")}
        name="delivery_fee"
        type="number"
        inputMode="decimal"
        min={0}
        max={10000}
        step={0.01}
        value={fields.delivery_fee}
        onChange={(event) => change("delivery_fee", event.target.value)}
        errors={validation.delivery_fee}
      />

      <div className="border border-border p-3">
        <p className="text-sm font-semibold text-foreground">
          {t("onboarding_location")}
        </p>
        <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
          {t("profile_location_hint")}
        </p>
        <p
          data-testid="profile-location-current"
          className="mt-2 text-sm font-semibold text-foreground"
        >
          {position === null
            ? t("profile_location_none")
            : t("onboarding_location_saved", {
                lat: position.lat,
                lng: position.lng,
              })}
        </p>
        {positionState === "error" ? (
          <p role="alert" className="mt-2 text-sm text-destructive">
            {t("profile_location_error")}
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
                setSaved(false);
              }}
            >
              {t("onboarding_location_remove")}
            </Button>
          )}
        </div>
        {positionErrors.length === 0 ? null : (
          <p role="alert" className="mt-1 text-sm text-destructive">
            {positionErrors.join(" ")}
          </p>
        )}
      </div>

      <fieldset className="border border-border p-3">
        <legend className="px-1 text-sm font-bold text-foreground">
          {t("profile_hours_title")}
        </legend>
        <p className="text-xs leading-relaxed text-muted-foreground">
          {t("profile_hours_hint")}
        </p>

        <div className="mt-2 flex flex-col divide-y divide-border">
          {WEEK_DAYS.map((day) => {
            const value = hours[day];
            const errors = dayErrors(day);
            const errorId = `profile-hours-${day}-error`;

            return (
              <div key={day} className="flex flex-col gap-2 py-3">
                <div className="flex flex-wrap items-center gap-3">
                  <p className="w-20 shrink-0 text-sm font-semibold text-foreground">
                    {dayLabels(day)}
                  </p>

                  <label className="inline-flex min-h-11 items-center gap-2 text-sm text-foreground">
                    <input
                      type="checkbox"
                      name={`closed_${day}`}
                      checked={value.closed}
                      onChange={(event) =>
                        changeDay(day, { closed: event.target.checked })
                      }
                      aria-label={`${dayLabels(day)} : ${t("profile_day_closed")}`}
                      className="h-5 w-5 border border-input"
                    />
                    {t("profile_day_closed")}
                  </label>

                  <div className="flex items-center gap-2">
                    <label
                      htmlFor={`profile-hours-${day}-open`}
                      className="sr-only"
                    >
                      {t("profile_open")} {dayLabels(day)}
                    </label>
                    <input
                      id={`profile-hours-${day}-open`}
                      type="time"
                      name={`open_${day}`}
                      value={value.open}
                      disabled={value.closed}
                      onChange={(event) =>
                        changeDay(day, { open: event.target.value })
                      }
                      aria-invalid={errors.length === 0 ? undefined : true}
                      aria-describedby={errors.length === 0 ? undefined : errorId}
                      className="min-h-11 border border-input bg-background px-2 text-base text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50"
                    />
                    <span aria-hidden="true" className="text-muted-foreground">
                      -
                    </span>
                    <label
                      htmlFor={`profile-hours-${day}-close`}
                      className="sr-only"
                    >
                      {t("profile_close")} {dayLabels(day)}
                    </label>
                    <input
                      id={`profile-hours-${day}-close`}
                      type="time"
                      name={`close_${day}`}
                      value={value.close}
                      disabled={value.closed}
                      onChange={(event) =>
                        changeDay(day, { close: event.target.value })
                      }
                      aria-invalid={errors.length === 0 ? undefined : true}
                      aria-describedby={errors.length === 0 ? undefined : errorId}
                      className="min-h-11 border border-input bg-background px-2 text-base text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:opacity-50"
                    />
                  </div>
                </div>

                {errors.length === 0 ? null : (
                  <p
                    id={errorId}
                    role="alert"
                    className="text-sm text-destructive"
                  >
                    {errors.join(" ")}
                  </p>
                )}
              </div>
            );
          })}
        </div>

        {openingHoursErrors.length === 0 ? null : (
          <p role="alert" className="mt-2 text-sm text-destructive">
            {openingHoursErrors.join(" ")}
          </p>
        )}
      </fieldset>

      {error === null ? null : (
        <p
          role="alert"
          data-testid="profile-error"
          className="border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
        >
          {error}
        </p>
      )}

      {saved ? (
        <p
          role="status"
          data-testid="profile-saved"
          className="border border-primary/40 bg-primary/5 p-3 text-sm leading-relaxed text-foreground"
        >
          {publiclyVisible
            ? t("profile_saved_public")
            : t("profile_saved_private")}
        </p>
      ) : null}

      <Button type="submit" size="lg" disabled={pending} className="w-full">
        {pending ? t("profile_saving") : t("profile_save")}
      </Button>
    </form>
  );
}
