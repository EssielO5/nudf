import type { FeaturedRestaurant } from "@/lib/featured-restaurant";
import {
  formatAddress,
  formatHour,
  formatPriceFcfa,
  formatTodayHours,
} from "@/lib/format";

/** Traducteur injecté : les tests servent le vrai catalogue français. */
export interface ProofTranslator {
  (key: string, values?: Record<string, string | number>): string;
}

export interface ProofItem {
  title: string;
  text: string;
  /** Fiche liée depuis cette preuve, seulement si la copie nomme la vedette. */
  detailSlug: string | null;
}

export interface ProofData {
  items: ProofItem[];
}

/**
 * « La preuve en 3 temps » (#30), construite hors composant pour être testée
 * sans navigateur ni API.
 *
 * Chaque preuve mord sur les données réellement disponibles : un plat et sa
 * date, la confirmation hebdomadaire, puis l'adresse, les horaires et le
 * contact. Un champ absent n'est ni inventé ni promis (A1, A2, A3) ; la copie
 * générique ne sert que sans vedette exploitable. Le lien de fiche suit la
 * même règle que la copie qui nomme le restaurant (A5).
 */
export function buildProofData(
  featured: FeaturedRestaurant | null,
  { t, now }: { t: ProofTranslator; now: Date },
): ProofData {
  const restaurant = featured?.restaurant ?? null;
  const firstDish = featured?.dishes[0] ?? null;
  const verifiedDate =
    restaurant !== null && restaurant.freshness_days !== null
      ? t("verified_date", { days: restaurant.freshness_days })
      : null;

  let thirdText = t("preuve3_fallback");
  let detailSlug: string | null = null;

  if (restaurant !== null) {
    detailSlug = restaurant.slug;

    const place = formatAddress(restaurant.address, restaurant.city);
    const details: string[] = [];

    const hours = formatTodayHours(restaurant.opening_hours, now);
    if (hours !== null) {
      details.push(
        hours.state === "open"
          ? t("preuve3_hours_open", {
              open: formatHour(hours.open),
              close: formatHour(hours.close),
            })
          : t("preuve3_hours_closed"),
      );
    }

    const phone = restaurant.phone?.trim() ?? "";
    details.push(
      phone === ""
        ? t("preuve3_contact_none")
        : t("preuve3_contact_phone", { phone }),
    );

    thirdText =
      place === ""
        ? t("preuve3_data_no_place", {
            restaurant: restaurant.name,
            details: details.join(" "),
          })
        : t("preuve3_data", {
            restaurant: restaurant.name,
            place,
            details: details.join(" "),
          });
  }

  return {
    items: [
      {
        title: t("preuve1_title"),
        text:
          restaurant !== null && firstDish !== null && verifiedDate !== null
            ? t("preuve1_data", {
                restaurant: restaurant.name,
                dish: firstDish.name,
                price: formatPriceFcfa(firstDish.price),
                date: verifiedDate,
              })
            : t("preuve1_fallback"),
        detailSlug: null,
      },
      {
        title: t("preuve2_title"),
        text:
          restaurant !== null && verifiedDate !== null
            ? t("preuve2_data", {
                restaurant: restaurant.name,
                date: verifiedDate,
              })
            : t("preuve2_fallback"),
        detailSlug: null,
      },
      {
        title: t("preuve3_title"),
        text: thirdText,
        detailSlug,
      },
    ],
  };
}
