"use client";

import * as React from "react";
import { useLocale, useTranslations } from "next-intl";
import { useRouter } from "next/navigation";
import { Button } from "@/components/ui/button";

type GeoStatus = "idle" | "loading" | "denied" | "unsupported";

/**
 * Accueil : bouton géoloc (coordonnées en query uniquement, jamais persistées
 * — ADR-002) + fallback saisie ville + lien liste complète.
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
        router.push(
          `/${locale}/restaurants?lat=${latitude}&lng=${longitude}`,
        );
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
    <div className="flex w-full max-w-md flex-col gap-4">
      <Button onClick={handleGeo} disabled={status === "loading"} size="lg">
        {status === "loading" ? t("geo_loading") : t("cta_geo")}
      </Button>
      {(status === "denied" || status === "unsupported") && (
        <p role="alert" className="text-center text-sm text-muted-foreground">
          {status === "denied" ? t("geo_denied_hint") : t("geo_unsupported")}
        </p>
      )}
      <form onSubmit={handleCity} className="flex gap-2">
        <label htmlFor="city" className="sr-only">
          {t("city_label")}
        </label>
        <input
          id="city"
          type="text"
          value={city}
          onChange={(event) => setCity(event.target.value)}
          placeholder={t("city_placeholder")}
          className="flex h-10 w-full rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
        />
        <Button type="submit" variant="secondary">
          {t("city_submit")}
        </Button>
      </form>
      <a
        href={`/${locale}/restaurants`}
        className="text-center text-sm text-primary underline-offset-4 hover:underline"
      >
        {t("cta_all")}
      </a>
    </div>
  );
}
