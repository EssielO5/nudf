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

/** Gamme de prix 1..4 → "●●○○" accessible. */
export function priceRangeLabel(range: string | null): string {
  const level = range === null ? 0 : Number.parseInt(range, 10);
  if (!Number.isFinite(level) || level < 1 || level > 4) {
    return "";
  }
  return `Gamme de prix ${level} sur 4`;
}
