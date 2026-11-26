import type {
  OpeningHours,
  OpeningHoursPayload,
} from "@nudf/shared-types";

/**
 * Horaires éditables du formulaire restaurateur (ticket #61).
 *
 * L'API attend les sept jours et une seule plage par jour (ADR-004 §4). Une
 * journée fermée s'écrit avec deux bornes nulles. L'état éditable garde les
 * heures saisies même quand la journée est fermée : la rouvrir ne perd rien.
 */

export const WEEK_DAYS = [
  "lundi",
  "mardi",
  "mercredi",
  "jeudi",
  "vendredi",
  "samedi",
  "dimanche",
] as const;

export type WeekDay = (typeof WEEK_DAYS)[number];

export interface EditableDayHours {
  closed: boolean;
  open: string;
  close: string;
}

export type EditableHours = Record<WeekDay, EditableDayHours>;

export const DEFAULT_OPEN = "11:00";
export const DEFAULT_CLOSE = "22:00";

/** État initial du formulaire, sans perdre les heures déjà enregistrées. */
export function editableHoursFrom(
  openingHours: OpeningHours | null,
): EditableHours {
  const result = {} as EditableHours;

  for (const day of WEEK_DAYS) {
    const stored = openingHours?.[day];
    const open = stored?.open?.trim() ?? "";
    const close = stored?.close?.trim() ?? "";

    result[day] = {
      closed: open === "" || close === "",
      open: open === "" ? DEFAULT_OPEN : open,
      close: close === "" ? DEFAULT_CLOSE : close,
    };
  }

  return result;
}

/** Charge utile de `PUT /api/v1/restaurant/profile` pour `opening_hours`. */
export function openingHoursPayload(hours: EditableHours): OpeningHoursPayload {
  const payload = {} as OpeningHoursPayload;

  for (const day of WEEK_DAYS) {
    const value = hours[day];

    payload[day] = value.closed
      ? { open: null, close: null }
      : { open: value.open, close: value.close };
  }

  return payload;
}
