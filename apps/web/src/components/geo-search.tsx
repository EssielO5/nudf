"use client";

import * as React from "react";
import Link from "next/link";
import { MapPin, Search } from "lucide-react";
import { useLocale, useTranslations } from "next-intl";
import { useRouter } from "next/navigation";

type GeoStatus = "idle" | "loading" | "denied" | "unsupported";

/**
 * Accueil : recherche par ville + géoloc (coordonnées en query uniquement,
 * jamais persistées - ADR-002). Le bouton géoloc est nommé « Autour de moi »
 * pour rester explicite et testable.
 */
export function GeoSearch(): React.JSX.Element {
  const t = useTranslations("Home");
  const locale = useLocale();
  const router = useRouter();
  const [status, setStatus] = React.useState<GeoStatus>("idle");
  const [city, setCity] = React.useState("");

  const handleGeo = (): void => {
    if (!("geolocation" in navigator)) {
      setStatus("unsupported");
      return;
    }
    setStatus("loading");
    navigator.geolocation.getCurrentPosition(
      (position) => {
        const { latitude, longitude } = position.coords;
        router.push(`/${locale}/restaurants?lat=${latitude}&lng=${longitude}`);
      },
      () => setStatus("denied"),
      { timeout: 10000 },
    );
  };

  const handleCity = (event: React.FormEvent<HTMLFormElement>): void => {
    event.preventDefault();
    const trimmed = city.trim();
    const query = trimmed !== "" ? `?city=${encodeURIComponent(trimmed)}` : "";
    router.push(`/${locale}/restaurants${query}`);
  };

  return (
    <div className="flex w-full min-w-0 max-w-xl flex-col gap-3">
      <form
        onSubmit={handleCity}
        className="flex w-full min-w-0 items-stretch gap-1 border border-border bg-card p-1.5"
      >
        <label htmlFor="city" className="sr-only">
          {t("city_label")}
        </label>
        <input
          id="city"
          type="text"
          value={city}
          onChange={(event) => setCity(event.target.value)}
          placeholder={t("city_placeholder")}
          className="min-h-12 min-w-0 flex-1 bg-transparent px-3 text-base text-card-foreground placeholder:text-muted-foreground focus-visible:outline-none"
        />
        <button
          type="submit"
          className="inline-flex min-h-12 shrink-0 items-center gap-2 bg-secondary px-4 text-sm font-bold text-secondary-foreground transition-colors hover:bg-primary hover:text-primary-foreground"
        >
          <Search size={17} aria-hidden="true" />
          {t("city_submit")}
        </button>
      </form>

      <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
        <button
          type="button"
          onClick={handleGeo}
          disabled={status === "loading"}
          className="inline-flex min-h-11 items-center gap-2 border border-primary-foreground/50 px-3 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary-foreground hover:text-primary disabled:opacity-60"
        >
          <MapPin size={16} aria-hidden="true" />
          {status === "loading" ? t("geo_loading") : t("cta_geo")}
        </button>
        <Link
          href={`/${locale}/restaurants`}
          className="inline-flex min-h-11 items-center text-sm font-semibold text-primary-foreground/80 underline decoration-primary-foreground/40 underline-offset-4 transition-colors hover:text-primary-foreground"
        >
          {t("cta_all")}
        </Link>
      </div>

      {(status === "denied" || status === "unsupported") ? (
        <p role="alert" className="max-w-md text-sm text-primary-foreground/85">
          {status === "denied" ? t("geo_denied_hint") : t("geo_unsupported")}
        </p>
      ) : null}
    </div>
  );
}
