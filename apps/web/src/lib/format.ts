import type { OpeningHours } from "@nudf/shared-types";

/** "11:00" → "11h", "11:30" → "11h30" (format lu sur l'accueil). */
export function formatHour(time: string): string {
  const match = /^(\d{1,2}):(\d{2})$/.exec(time.trim());
  if (match === null) {
    return time;
  }
  const hours = match[1] ?? "";
  const minutes = match[2] ?? "";
  return minutes === "00" ? `${hours}h` : `${hours}h${minutes}`;
}

/**
 * Adresse affichable, sans répéter la ville qu'elle contient déjà (A4).
 * L'adresse prime : la ville n'est ajoutée que si elle manque.
 */
export function formatAddress(
  address: string | null,
  city: string | null,
): string {
  const cleanAddress = address?.trim() ?? "";
  const cleanCity = city?.trim() ?? "";

  if (cleanAddress === "") {
    return cleanCity;
  }
  if (
    cleanCity === "" ||
    cleanAddress.toLowerCase().includes(cleanCity.toLowerCase())
  ) {
    return cleanAddress;
  }
  return `${cleanAddress}, ${cleanCity}`;
}

/** Horaires du jour courant, tels que lus dans `opening_hours`. */
export type TodayHours =
  | { state: "open"; open: string; close: string }
  | { state: "closed" };

const DAY_KEYS: Record<string, string> = {
  monday: "lundi",
  tuesday: "mardi",
  wednesday: "mercredi",
  thursday: "jeudi",
  friday: "vendredi",
  saturday: "samedi",
  sunday: "dimanche",
};

/** Clé `opening_hours` du jour courant, calculée à Cotonou (jamais serveur). */
function todayOpeningHoursKey(now: Date): string {
  const weekday = new Intl.DateTimeFormat("en-US", {
    timeZone: "Africa/Porto-Novo",
    weekday: "long",
  })
    .format(now)
    .toLowerCase();

  return DAY_KEYS[weekday] ?? "";
}

/**
 * Horaires du jour (A1) : `null` quand la donnée manque réellement, `closed`
 * quand le jour est décrit sans ouverture. L'appelant n'affiche alors aucun
 * fragment plutôt que de promettre un horaire inconnu.
 */
export function formatTodayHours(
  openingHours: OpeningHours | null,
  now: Date,
): TodayHours | null {
  if (openingHours === null) {
    return null;
  }

  const day = todayOpeningHoursKey(now);
  const hours = day === "" ? undefined : openingHours[day];
  if (hours === undefined) {
    return null;
  }

  const open = hours.open?.trim() ?? "";
  const close = hours.close?.trim() ?? "";
  if (open === "" && close === "") {
    return { state: "closed" };
  }
  // Donnée incomplète : on ne conclut ni ouvert ni fermé, la copie n'affirme
  // alors aucun horaire plutôt que d'inventer une fermeture.
  if (open === "" || close === "") {
    return null;
  }

  return { state: "open", open, close };
}

/** Mètres → "850 m" / "2,4 km". */
export function formatDistance(meters: number): string {
  if (!Number.isFinite(meters) || meters < 0) {
    return "-";
  }
  if (meters < 1000) {
    return `${Math.round(meters)} m`;
  }
  return `${(meters / 1000).toFixed(1).replace(".", ",")} km`;
}

/** Centimes XOF → "2 500 FCFA" (fr-FR, ADR-004). */
export function formatPriceFcfa(centimes: number): string {
  return `${new Intl.NumberFormat("fr-FR").format(centimes / 100)} FCFA`;
}

/** Entier brut lisible en français : "1 234" (vues, clics). */
export function formatCount(value: number): string {
  return new Intl.NumberFormat("fr-FR").format(value);
}

/**
 * Date longue au jour près à Cotonou : "29 octobre 2026". `locale` permet de
 * réutiliser le même formateur pour les écrans fr et en ; une date nulle ou
 * illisible est rendue vide pour que l'appelant n'invente rien.
 */
export function formatLongDate(
  iso: string | null,
  locale = "fr-FR",
): string {
  if (iso === null) {
    return "";
  }

  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) {
    return "";
  }

  return new Intl.DateTimeFormat(locale, {
    dateStyle: "long",
    timeZone: "Africa/Porto-Novo",
  }).format(date);
}

/**
 * Date de dernière vérification, au jour près à Cotonou : "29 octobre 2026".
 * Conservée pour les écrans existants ; `formatLongDate` couvre les nouveaux
 * usages (date de soumission, de décision) avec la même règle d'affichage.
 */
export function formatVerificationDate(iso: string): string {
  return formatLongDate(iso);
}

/**
 * Date et heure à Cotonou : "27 nov. 2026, 14:05". Utilisée par la frise de
 * commande (ticket #73) ; une valeur illisible reste vide.
 */
export function formatDateTime(
  iso: string | null,
  locale = "fr-FR",
): string {
  if (iso === null) {
    return "";
  }

  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) {
    return "";
  }

  return new Intl.DateTimeFormat(locale, {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone: "Africa/Porto-Novo",
  }).format(date);
}

/**
 * Frais de livraison éditables : centimes vers FCFA avec deux décimales.
 *
 * L'affichage doit préserver un montant en centimes non multiple de 100. Un
 * arrondi à l'entier FCFA ferait perdre la valeur au premier enregistrement
 * d'un autre champ de la fiche (revue #72).
 */
export function formatDeliveryFeeInput(centimes: number): string {
  return (centimes / 100).toFixed(2);
}

/** Saisie FCFA (virgule ou point) vers centimes, sans perte. */
export function deliveryFeeCentimesFromInput(value: string): number {
  const amount = Number(value.replace(",", "."));

  return Number.isFinite(amount) ? Math.round(amount * 100) : Number.NaN;
}

/** Gamme de prix 1..4 → "●●○○" accessible. */
export function priceRangeLabel(range: string | null): string {
  const level = range === null ? 0 : Number.parseInt(range, 10);
  if (!Number.isFinite(level) || level < 1 || level > 4) {
    return "";
  }
  return `Gamme de prix ${level} sur 4`;
}
