import type { MenuResponse } from "@nudf/shared-types";

export type MenuCategoryEntry = MenuResponse["categories"][number];

interface MenuCategoryNavProps {
  categories: MenuCategoryEntry[];
  label: string;
}

/**
 * Accès rapide aux catégories, partagé par les menus en sections et en deux
 * colonnes. Le défilement horizontal reste borné au conteneur : aucun
 * débordement de page sur mobile.
 */
export function MenuCategoryNav({
  categories,
  label,
}: MenuCategoryNavProps): React.JSX.Element | null {
  if (categories.length === 0) {
    return null;
  }

  return (
    <nav
      aria-label={label}
      className="sticky top-16 z-10 -mx-1 mb-5 overflow-x-auto border-b border-border bg-background/95 py-2 backdrop-blur"
    >
      <ul className="flex gap-2">
        {categories.map(({ category }) => (
          <li key={category.id} className="shrink-0">
            <a
              href={`#cat-${category.id}`}
              className="inline-flex min-h-11 items-center whitespace-nowrap border border-border px-3 text-sm font-semibold transition-colors hover:border-primary hover:bg-primary hover:text-primary-foreground"
            >
              {category.name}
            </a>
          </li>
        ))}
      </ul>
    </nav>
  );
}
