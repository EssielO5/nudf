import { Flame } from "lucide-react";
import { getTranslations } from "next-intl/server";

interface SiteHeaderProps {
  locale: string;
}

export async function SiteHeader({
  locale,
}: SiteHeaderProps): Promise<React.JSX.Element> {
  const t = await getTranslations("Nav");

  return (
    <header className="sticky top-0 z-50 border-b bg-background/95 backdrop-blur">
      <div className="container flex h-14 items-center justify-between gap-4">
        <a
          href={`/${locale}`}
          className="inline-flex items-center gap-2 text-lg font-bold"
        >
          <Flame size={20} aria-hidden className="text-primary" />
          Nùdutin
        </a>
        <nav
          aria-label={t("main")}
          className="flex items-center gap-4 text-sm"
        >
          <a href={`/${locale}`} className="hover:underline">
            {t("home")}
          </a>
          <a
            href={`/${locale}/restaurants`}
            className="hover:underline"
          >
            {t("restaurants")}
          </a>
        </nav>
      </div>
    </header>
  );
}
