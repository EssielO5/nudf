import Link from "next/link";
import { getTranslations } from "next-intl/server";

interface AdminLayoutProps {
  children: React.ReactNode;
  params: Promise<{ locale: string }>;
}

/**
 * Cadre commun du back-office admin (ticket #75).
 *
 * La navigation reste volontairement minimale : validation des restaurants,
 * commandes et reversements. Les pages appliquent elles-mêmes le contrôle de
 * session et de rôle ; ce layout ne rend aucune donnée métier.
 */
export default async function AdminLayout({
  children,
  params,
}: AdminLayoutProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "AdminOrders" });

  return (
    <>
      <div className="border-b border-border bg-card">
        <div className="container">
          <nav
            aria-label={t("nav_label")}
            className="flex flex-wrap items-center gap-1 py-2 text-sm font-semibold"
          >
            <Link
              href={`/${locale}/admin/restaurants`}
              className="inline-flex min-h-11 items-center border border-transparent px-3 text-foreground underline-offset-4 hover:border-border hover:bg-accent/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("nav_restaurants")}
            </Link>
            <Link
              href={`/${locale}/admin/commandes`}
              className="inline-flex min-h-11 items-center border border-transparent px-3 text-foreground underline-offset-4 hover:border-border hover:bg-accent/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("nav_orders")}
            </Link>
            <Link
              href={`/${locale}/admin/reversements`}
              className="inline-flex min-h-11 items-center border border-transparent px-3 text-foreground underline-offset-4 hover:border-border hover:bg-accent/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("nav_settlements")}
            </Link>
            <Link
              href={`/${locale}/admin/erreurs`}
              className="inline-flex min-h-11 items-center border border-transparent px-3 text-foreground underline-offset-4 hover:border-border hover:bg-accent/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("nav_errors")}
            </Link>
          </nav>
        </div>
      </div>
      {children}
    </>
  );
}
