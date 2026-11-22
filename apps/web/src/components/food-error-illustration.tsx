interface FoodErrorIllustrationProps {
  className?: string;
}

/**
 * Bol fumant des pages d'erreur (#47) : dessiné, pas un emoji, pour rester
 * dans le vocabulaire MAQUIS et se colorer avec les jetons du thème.
 */
export function FoodErrorIllustration({
  className = "h-16 w-16 text-primary",
}: FoodErrorIllustrationProps): React.JSX.Element {
  return (
    <svg
      viewBox="0 0 72 72"
      aria-hidden="true"
      className={className}
      fill="none"
      stroke="currentColor"
      strokeWidth="2.25"
      strokeLinecap="round"
      strokeLinejoin="round"
    >
      <path d="M12 34h48c0 13.25-10.75 24-24 24S12 47.25 12 34Z" />
      <path d="M9 34h54" />
      <path
        d="M25 24c-2.5-4.5 2.5-7 0-11.5M36 24c-2.5-4.5 2.5-7 0-11.5M47 24c-2.5-4.5 2.5-7 0-11.5"
        className="text-secondary"
        opacity="0.9"
      />
      <path d="M27 41c2.7 2 5.7 3 9 3s6.3-1 9-3" />
    </svg>
  );
}
