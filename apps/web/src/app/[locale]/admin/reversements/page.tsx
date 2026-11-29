import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { notFound, redirect } from "next/navigation";
import { ApiClientError } from "@/lib/api-client";
import { getAdminRestaurantOptions } from "@/lib/admin-orders-server";
import { getSettlements } from "@/lib/admin-settlements-server";
import { getSessionUser } from "@/lib/auth-server";
import { SettlementPanel } from "./settlement-panel";

interface AdminSettlementsPageProps {
  params: Promise<{ locale: string }>;
}

export async function generateMetadata({
  params,
}: AdminSettlementsPageProps): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "AdminSettlements" });

  return {
    title: `${t("title")} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

/**
 * Reversements restaurant (ticket #84).
 *
 * L'écran n'envoie qu'un restaurant et une période : le serveur calcule le
 * brut, les frais FedaPay et le net depuis les paiements approuvés. La page
 * est réservée au rôle admin ; l'API applique la Policy et l'audit.
 */
export default async function AdminSettlementsPage({
  params,
}: AdminSettlementsPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  if (user.role !== "admin") {
    notFound();
  }

  const t = await getTranslations({ locale, namespace: "AdminSettlements" });

  let restaurants;
  let settlements;

  try {
    [restaurants, settlements] = await Promise.all([
      getAdminRestaurantOptions(),
      getSettlements({ perPage: 20 }),
    ]);
  } catch (error) {
    if (error instanceof ApiClientError && error.status === 403) {
      notFound();
    }

    throw error;
  }

  return (
    <main className="container flex flex-col gap-6 py-8 md:py-12">
      <header className="flex flex-col gap-2">
        <p className="text-xs font-bold uppercase tracking-[0.16em] text-secondary">
          {t("eyebrow")}
        </p>
        <h1 className="font-display text-3xl font-extrabold leading-tight text-foreground sm:text-4xl">
          {t("title")}
        </h1>
        <p className="max-w-3xl text-sm leading-relaxed text-muted-foreground">
          {t("intro")}
        </p>
      </header>

      <SettlementPanel
        locale={locale}
        restaurants={restaurants}
        initial={settlements.data}
      />
    </main>
  );
}
