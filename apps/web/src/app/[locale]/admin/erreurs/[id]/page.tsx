import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { notFound, redirect } from "next/navigation";
import { ApiClientError } from "@/lib/api-client";
import { getAdminError } from "@/lib/admin-errors-server";
import { getSessionUser } from "@/lib/auth-server";
import { AdminErrorDetailScreen } from "./admin-error-detail";

interface AdminErrorDetailPageProps {
  params: Promise<{ locale: string; id: string }>;
}

export async function generateMetadata({
  params,
}: AdminErrorDetailPageProps): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "AdminErrors" });

  return {
    title: `${t("title")} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

/**
 * Détail admin d'une erreur (ticket #58).
 *
 * Réservé au rôle `admin` ; l'API applique le même contrôle et journalise
 * chaque accès. Le contexte de requête et la trace restent masqués jusqu'à la
 * révélation explicite.
 */
export default async function AdminErrorDetailPage({
  params,
}: AdminErrorDetailPageProps): Promise<React.JSX.Element> {
  const { locale, id } = await params;

  if (!/^\d+$/.test(id)) {
    notFound();
  }

  const errorId = Number(id);

  if (!Number.isSafeInteger(errorId) || errorId < 1) {
    notFound();
  }

  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  if (user.role !== "admin") {
    notFound();
  }

  let event;

  try {
    event = await getAdminError(errorId);
  } catch (error) {
    if (
      error instanceof ApiClientError &&
      (error.status === 403 || error.status === 404)
    ) {
      notFound();
    }

    throw error;
  }

  return <AdminErrorDetailScreen locale={locale} initial={event} />;
}
