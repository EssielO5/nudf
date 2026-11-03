"use client";

import * as React from "react";
import { SlidersHorizontal } from "lucide-react";
import { useTranslations } from "next-intl";
import { usePathname, useSearchParams } from "next/navigation";
import { readPerPage } from "@/lib/pagination";

const CUISINES = [
  "Béninoise",
  "Italienne",
  "Japonaise",
  "Fast-food",
  "Française",
  "Sénégalaise",
  "Chinoise",
  "Ivoirienne",
  "Mexicaine",
] as const;

/**
 * Filtres de la liste (cuisine, prix, tri, fraîcheur). Les params de contexte
 * (geo, ville, per_page) sont conservés ; la page repart de 1.
 */
export function RestaurantFilters(): React.JSX.Element {
  const t = useTranslations("Restaurants");
  const pathname = usePathname();
  const searchParams = useSearchParams();
  const hasGeo =
    searchParams.get("lat") !== null && searchParams.get("lng") !== null;

  const handleSubmit = (event: React.FormEvent<HTMLFormElement>): void => {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const next = new URLSearchParams();

    for (const key of ["lat", "lng", "radius", "city"] as const) {
      const value = searchParams.get(key);
      if (value !== null && value !== "") {
        next.set(key, value);
      }
    }

    // Taille de page : on garde la valeur effective (bornée), pas le brut.
    const perPage = searchParams.get("per_page");
    if (perPage !== null) {
      next.set("per_page", String(readPerPage(perPage)));
    }

    for (const key of ["cuisine_type", "price_range", "sort"] as const) {
      const value = form.get(key);
      if (typeof value === "string" && value !== "") {
        next.set(key, value);
      }
    }

    if (form.get("fresh") === "1") {
      next.set("fresh", "1");
    }

    const query = next.toString();
    const href = query !== "" ? `${pathname}?${query}` : pathname;

    // Next 15.5 : `router.push` depuis un submit de formulaire peut recevoir le
    // payload RSC (200) sans committer l'URL ni les données en build de
    // production (vercel/next.js#83386). Une navigation document garantit que
    // l'URL et la liste filtrée correspondent, sans dépendre du routeur client.
    window.location.assign(href);
  };

  const selectClass =
    "min-h-10 border border-border bg-background px-2.5 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring";

  return (
    <form
      onSubmit={handleSubmit}
      className="sticky top-16 z-10 flex flex-wrap items-end gap-3 border border-border bg-background/95 p-3 backdrop-blur"
      aria-label={t("title")}
    >
      <span className="mb-1 hidden items-center gap-1.5 self-center text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground sm:flex">
        <SlidersHorizontal size={14} aria-hidden="true" />
        Filtrer
      </span>
      <label className="flex min-w-32 flex-1 flex-col gap-1 text-xs font-semibold text-muted-foreground">
        {t("filter_cuisine")}
        <select
          name="cuisine_type"
          defaultValue={searchParams.get("cuisine_type") ?? ""}
          className={selectClass}
        >
          <option value="">{t("filter_cuisine_all")}</option>
          {CUISINES.map((cuisine) => (
            <option key={cuisine} value={cuisine}>
              {cuisine}
            </option>
          ))}
        </select>
      </label>
      <label className="flex min-w-24 flex-1 flex-col gap-1 text-xs font-semibold text-muted-foreground">
        {t("filter_price")}
        <select
          name="price_range"
          defaultValue={searchParams.get("price_range") ?? ""}
          className={selectClass}
        >
          <option value="">{t("filter_price_all")}</option>
          <option value="1">1 / 4</option>
          <option value="2">2 / 4</option>
          <option value="3">3 / 4</option>
          <option value="4">4 / 4</option>
        </select>
      </label>
      <label className="flex min-w-32 flex-1 flex-col gap-1 text-xs font-semibold text-muted-foreground">
        {t("sort_label")}
        <select
          name="sort"
          defaultValue={searchParams.get("sort") ?? ""}
          className={selectClass}
        >
          <option value="">{t("sort_rating")}</option>
          <option value="name">{t("sort_name")}</option>
          {hasGeo ? (
            <option value="distance">{t("sort_distance")}</option>
          ) : null}
        </select>
      </label>
      <label className="flex min-h-10 items-center gap-2 text-sm font-semibold text-foreground">
        <input
          type="checkbox"
          name="fresh"
          value="1"
          defaultChecked={searchParams.get("fresh") === "1"}
          className="h-4 w-4 accent-primary"
        />
        {t("filter_fresh")}
      </label>
      <button
        type="submit"
        className="min-h-10 bg-secondary px-4 text-sm font-bold text-secondary-foreground transition-colors hover:bg-primary hover:text-primary-foreground"
      >
        {t("apply")}
      </button>
    </form>
  );
}
