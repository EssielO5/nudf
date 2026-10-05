const PALETTES: Array<readonly [string, string]> = [
  ["#C2410C", "#7C2D12"],
  ["#0F766E", "#134E4A"],
  ["#B45309", "#78350F"],
  ["#0E7490", "#164E63"],
  ["#4D7C0F", "#1A2E05"],
  ["#9A3412", "#431407"],
];

function hashSlug(slug: string): number {
  let hash = 0;
  for (let index = 0; index < slug.length; index += 1) {
    const code = slug.charCodeAt(index);
    if (!Number.isNaN(code)) {
      hash = (hash * 31 + code) | 0;
    }
  }
  return Math.abs(hash);
}

interface RestaurantVisualProps {
  slug: string;
  name: string;
  size?: "md" | "lg";
}

/**
 * Visuel placeholder déterministe (dégradé + initiale) en attendant de
 * vraies photos. Couleurs en style inline (hors Tailwind JIT volontairement).
 */
export function RestaurantVisual({
  slug,
  name,
  size = "md",
}: RestaurantVisualProps): React.JSX.Element {
  const palette = PALETTES[hashSlug(slug) % PALETTES.length] ?? PALETTES[0];
  const [from, to] = palette ?? ["#C2410C", "#7C2D12"];
  const initial = name.trim().charAt(0).toUpperCase();

  return (
    <div
      data-testid="restaurant-visual"
      aria-hidden="true"
      style={{
        background: `linear-gradient(135deg, ${from}, ${to})`,
      }}
      className={
        size === "lg"
          ? "flex h-48 items-center justify-center md:h-64"
          : "flex h-32 items-center justify-center"
      }
    >
      <span className="text-5xl font-bold text-white/90">{initial}</span>
    </div>
  );
}
