import { getTranslations } from "next-intl/server";

interface SiteHeaderProps {
  locale: string;
}

/**
 * En-tête MAQUIS : sable, palmier, accent hibiscus. Le wordmark est le seul
 * élément fixe ; la navigation reste standard (pas de costume).
 */
export async function SiteHeader({
  locale,
}: SiteHeaderProps): Promise<React.JSX.Element> {
  const t = await getTranslations("Nav");

  return (
    <header className="sticky top-0 z-50 border-b border-border/80 bg-background/95 backdrop-blur">
      <div className="container flex h-16 items-center justify-between gap-6">
        <a
          href={`/${locale}`}
          className="inline-flex min-h-11 items-center gap-2.5 font-display text-2xl font-extrabold tracking-tight text-foreground"
        >
          <span
            aria-hidden="true"
            className="grid h-8 w-8 place-items-center border-2 border-accent bg-primary text-sm text-primary-foreground"
          >
            N
          </span>
          Nùdutin
        </a>
        <nav
          aria-label={t("main")}
          className="hidden items-center gap-7 text-sm font-semibold text-muted-foreground md:flex"
        >
          <a
            className="inline-flex min-h-11 items-center transition-colors hover:text-foreground"
            href={`/${locale}/restaurants`}
          >
            {t("tables")}
          </a>
          <a
            className="inline-flex min-h-11 items-center transition-colors hover:text-foreground"
            href={`/${locale}#preuve`}
          >
            {t("preuve")}
          </a>
          <a
            href={`/${locale}/restaurants`}
            className="inline-flex min-h-11 items-center bg-secondary px-4 text-secondary-foreground transition-colors hover:bg-primary hover:text-primary-foreground"
          >
            {t("cta")}
          </a>
        </nav>
        <a
          href={`/${locale}/restaurants`}
          className="inline-flex min-h-11 items-center bg-secondary px-3 text-xs font-bold text-secondary-foreground md:hidden"
        >
          {t("cta")}
        </a>
      </div>
    </header>
  );
}
