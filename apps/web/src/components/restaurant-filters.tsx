"use client";

import * as React from "react";
import { useTranslations } from "next-intl";
import { usePathname, useRouter, useSearchParams } from "next/navigation";
import { Button } from "@/components/ui/button";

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
 * Filtres de la liste (cuisine, prix, tri). Les params geo éventuels
 * (lat/lng/radius) sont conservés via champs cachés ; la page repart de 1.
 */
export function RestaurantFilters(): React.JSX.Element {
  const t = useTranslations("Restaurants");
  const router = useRouter();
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
    router.push(query !== "" ? `${pathname}?${query}` : pathname);
  };

  const selectClass =
    "h-10 rounded-md border border-input bg-background px-3 py-2 text-sm ring-offset-background focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2";

  return (
    <form
      onSubmit={handleSubmit}
      className="flex flex-wrap items-end gap-3"
      aria-label={t("title")}
    >
      <label className="flex flex-col gap-1 text-sm">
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
      <label className="flex flex-col gap-1 text-sm">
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
      <label className="flex flex-col gap-1 text-sm">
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
      <label className="flex items-center gap-2 text-sm">
        <input
          type="checkbox"
          name="fresh"
          value="1"
          defaultChecked={searchParams.get("fresh") === "1"}
          className="h-4 w-4"
        />
        {t("filter_fresh")}
      </label>
      <Button type="submit">{t("apply")}</Button>
    </form>
  );
}
