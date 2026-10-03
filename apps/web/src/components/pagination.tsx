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
  const query = new URLSearchParams({ ...params, page: String(page) });
  return `${basePath}?${query.toString()}`;
}

/** Pagination serveur (liens, pas d'état client). */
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
          className={cn(buttonVariants({ variant: "outline" }))}
        >
          {prevLabel}
        </a>
      ) : null}
      <span className="text-sm text-muted-foreground">
        {pageLabel(meta.current_page, meta.last_page)}
      </span>
      {meta.current_page < meta.last_page ? (
        <a
          href={href(basePath, params, meta.current_page + 1)}
          className={cn(buttonVariants({ variant: "outline" }))}
        >
          {nextLabel}
        </a>
      ) : null}
    </nav>
  );
}
