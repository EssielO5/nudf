import { describe, expect, it } from "vitest";
import { createTranslator } from "next-intl";
import type { Dish, OpeningHours, Restaurant } from "@nudf/shared-types";
import type { FeaturedRestaurant } from "@/lib/featured-restaurant";
import { buildProofData, type ProofTranslator } from "@/lib/proof";
import { formatPriceFcfa } from "@/lib/format";
import messages from "../../messages/fr.json";

/**
 * Traducteur réel du catalogue français : la copie testée est celle servie.
 * `createTranslator` type les clés du catalogue ; `ProofTranslator` accepte une
 * clé libre pour garder `proof.ts` indépendant de next-intl. Le cast est
 * volontaire et confiné au test : le runtime reste le vrai traducteur.
 */
const t = createTranslator({
  locale: "fr",
  messages,
  namespace: "Home",
}) as unknown as ProofTranslator;

/** Dimanche 1er novembre 2026, 11 h à Cotonou (UTC+1). */
const SUNDAY_NOON = new Date("2026-11-01T10:00:00Z");

const SEED_HOURS: OpeningHours = {
  lundi: { open: "11:00", close: "23:00" },
  dimanche: { open: "12:00", close: "22:00" },
};

function restaurant(overrides: Partial<Restaurant> = {}): Restaurant {
  return {
    id: 1,
    name: "Le Palais Béninois",
    slug: "le-palais-beninois",
    description: null,
    phone: "+22921300000",
    email: null,
    address: "Rue 123, Cotonou",
    city: "Cotonou",
    country: "BJ",
    cuisine_type: "Béninoise",
    price_range: "3",
    delivery_fee: 0,
    cover_image: null,
    logo: null,
    opening_hours: SEED_HOURS,
    rating_average: 4.8,
    rating_count: 132,
    views_count: 0,
    clicks_count: 0,
    is_verified: true,
    is_active: true,
    is_demo: true,
    card_variant: "standard",
    menu_variant: "sections",
    menu_updated_at: null,
    freshness_days: 2,
    ...overrides,
  };
}

function dish(overrides: Partial<Dish> = {}): Dish {
  return {
    id: 10,
    name: "Attiéké",
    description: null,
    price: 250_000,
    image: null,
    ingredients: [],
    allergens: [],
    is_available: true,
    is_featured: true,
    preparation_time: null,
    ...overrides,
  };
}

function featured(
  overrides: Partial<Restaurant> = {},
  dishes: readonly Dish[] = [dish()],
): FeaturedRestaurant {
  return { restaurant: restaurant(overrides), dishes: [...dishes] };
}

describe("buildProofData", () => {
  it("garde les trois titres de la spec, dans l'ordre", () => {
    const items = buildProofData(null, { t, now: SUNDAY_NOON });

    expect(items.map(({ title }) => title)).toEqual([
      "Un menu daté",
      "Un restaurateur qui confirme",
      "Une adresse où aller",
    ]);
  });

  it("sans vedette : trois copies génériques et aucun lien de fiche", () => {
    const items = buildProofData(null, { t, now: SUNDAY_NOON });

    expect(items.map(({ text }) => text)).toEqual([
      t("preuve1_fallback"),
      t("preuve2_fallback"),
      t("preuve3_fallback"),
    ]);
    expect(items.map(({ detailSlug }) => detailSlug)).toEqual([
      null,
      null,
      null,
    ]);
  });

  it("vedette complète : plat daté, adresse, téléphone et horaires du jour", () => {
    const items = buildProofData(featured(), { t, now: SUNDAY_NOON });

    expect(items[0]?.text).toBe(
      `Chez Le Palais Béninois, « Attiéké » à ${formatPriceFcfa(250_000)}. Vérifié il y a 2 jours.`,
    );
    expect(items[1]?.text).toBe(
      "Le Palais Béninois confirme son menu chaque semaine. Vérifié il y a 2 jours.",
    );
    // A4 : la ville déjà contenue dans l'adresse n'est pas répétée.
    expect(items[2]?.text).toBe(
      "Chez Le Palais Béninois : Rue 123, Cotonou. Ouvert aujourd'hui : 12h-22h. Tél. +22921300000.",
    );
    expect(items[2]?.detailSlug).toBe("le-palais-beninois");
  });

  it("signale un jour de fermeture sans laisser croire à un horaire", () => {
    const items = buildProofData(
      featured({
        opening_hours: {
          ...SEED_HOURS,
          dimanche: { open: null, close: null },
        },
      }),
      { t, now: SUNDAY_NOON },
    );

    expect(items[2]?.text).toContain("Fermé aujourd'hui.");
    expect(items[2]?.text).not.toContain("Ouvert");
  });

  it("horaires inconnus : aucun fragment horaires dans la copie", () => {
    const items = buildProofData(
      featured({ opening_hours: null }),
      { t, now: SUNDAY_NOON },
    );

    expect(items[2]?.text).toBe(
      "Chez Le Palais Béninois : Rue 123, Cotonou. Tél. +22921300000.",
    );
    expect(items[2]?.text).not.toMatch(/Ouvert|Fermé|horaires/);
  });

  it("sans ville ni adresse : garde le téléphone et nomme la vedette (A2, A5)", () => {
    const items = buildProofData(
      featured({ city: null, address: null, opening_hours: null }),
      { t, now: SUNDAY_NOON },
    );

    expect(items[2]?.text).toBe(
      "Chez Le Palais Béninois. Tél. +22921300000.",
    );
    expect(items[2]?.text).not.toContain("preuve3_fallback");
    expect(items[2]?.detailSlug).toBe("le-palais-beninois");
  });

  it("sans téléphone : la copie ne promet ni téléphone ni champ absent (A3)", () => {
    const items = buildProofData(
      featured({ phone: null, opening_hours: null }),
      { t, now: SUNDAY_NOON },
    );

    expect(items[2]?.text).toBe(
      "Chez Le Palais Béninois : Rue 123, Cotonou. La fiche donne les informations disponibles.",
    );
    expect(items[2]?.text).not.toMatch(/téléphone|Tél\./i);
  });

  it("vedette sans plat disponible : seule la preuve 01 reste générique", () => {
    const items = buildProofData(featured({}, []), {
      t,
      now: SUNDAY_NOON,
    });

    expect(items[0]?.text).toBe(t("preuve1_fallback"));
    expect(items[1]?.text).toContain("Le Palais Béninois");
    expect(items[2]?.text).toContain("Le Palais Béninois");
  });

  it("sans date de vérification : aucune date inventée et preuves 01 et 02 génériques", () => {
    const items = buildProofData(
      featured({ freshness_days: null }),
      { t, now: SUNDAY_NOON },
    );

    expect(items[0]?.text).toBe(t("preuve1_fallback"));
    expect(items[1]?.text).toBe(t("preuve2_fallback"));
    expect(items[2]?.text).toContain("Le Palais Béninois");
  });
});
