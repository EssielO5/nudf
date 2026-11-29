import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { notFound, redirect } from "next/navigation";
import { ApiClientError } from "@/lib/api-client";
import { getAdminPlans } from "@/lib/admin-plans-server";
import { getSessionUser } from "@/lib/auth-server";
import { getAdminRestaurants } from "@/lib/onboarding-server";
import { AdminRestaurantsScreen } from "./admin-restaurants-screen";

interface AdminRestaurantsPageProps {
  params: Promise<{ locale: string }>;
}

export async function generateMetadata({
  params,
}: AdminRestaurantsPageProps): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "Admin" });

  return {
    title: `${t("title")} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

/**
 * Validation admin des restaurants (ticket #60).
 *
 * Page privée : un visiteur est redirigé vers la connexion, un compte non
 * admin reçoit un 404 HTML. L'API applique de toute façon `role:admin` et la
 * Policy ; ce contrôle évite seulement d'afficher une coquille vide.
 */
export default async function AdminRestaurantsPage({
  params,
}: AdminRestaurantsPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  if (user.role !== "admin") {
    notFound();
  }

  let list;
  let plans;

  try {
    [list, plans] = await Promise.all([
      getAdminRestaurants(),
      getAdminPlans(),
    ]);
  } catch (error) {
    if (error instanceof ApiClientError && error.status === 403) {
      notFound();
    }

    throw error;
  }

  return (
    <AdminRestaurantsScreen
      locale={locale}
      initial={list.data}
      plans={plans.data}
    />
  );
}
