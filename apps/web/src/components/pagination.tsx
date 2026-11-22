import type { PaginationMeta } from "@nudf/shared-types";
import { buttonVariants } from "@/components/ui/button";
import { cn } from "@/lib/utils";

interface PaginationProps {
  meta: PaginationMeta;
  basePath: string;
  params: Record<string, string>;
  prevLabel: string;
  nextLabel: string;
  pageLabel: (page: number, pages: number) => string;
}

function href(
  basePath: string,
  params: Record<string, string>,
  page: number,
): string {
  const query = new URLSearchParams(params);
  // La page 1 est le canonical de la liste : pas de `page=1` dupliqué.
  if (page > 1) {
    query.set("page", String(page));
  }
  const search = query.toString();
  return search === "" ? basePath : `${basePath}?${search}`;
}

/**
 * Pagination serveur (liens, pas d'état client).
 *
 * Ces deux liens restent des ancres natives : `next/link` vers la même route
 * avec d'autres search params reçoit le payload RSC (200) sans committer
 * l'URL en build de production Next 15.5 (même défaut que le formulaire de
 * filtres, cf. `restaurant-filters.tsx` et vercel/next.js#83386). Une
 * navigation document garantit que l'URL et la page affichée correspondent.
 */
export function Pagination({
  meta,
  basePath,
  params,
  prevLabel,
  nextLabel,
  pageLabel,
}: PaginationProps): React.JSX.Element {
  if (meta.last_page <= 1) {
    return <></>;
  }

  return (
    <nav
      className="flex items-center justify-center gap-4"
      aria-label={pageLabel(meta.current_page, meta.last_page)}
    >
      {meta.current_page > 1 ? (
        <a
          href={href(basePath, params, meta.current_page - 1)}
          rel="prev"
          className={cn(buttonVariants({ variant: "outline" }))}
        >
          {prevLabel}
        </a>
      ) : null}
      <span
        className="text-sm text-muted-foreground"
        aria-current="page"
      >
        {pageLabel(meta.current_page, meta.last_page)}
      </span>
      {meta.current_page < meta.last_page ? (
        <a
          href={href(basePath, params, meta.current_page + 1)}
          rel="next"
          className={cn(buttonVariants({ variant: "outline" }))}
        >
          {nextLabel}
        </a>
      ) : null}
    </nav>
  );
}
