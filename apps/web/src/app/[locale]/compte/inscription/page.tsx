import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { redirect } from "next/navigation";
import { AuthShell } from "@/components/auth/auth-shell";
import { homePathFor } from "@/lib/account-route";
import { getSessionUser } from "@/lib/auth-server";
import { ClientRegisterForm } from "./client-register-form";

interface ClientRegisterPageProps {
  params: Promise<{ locale: string }>;
}

export async function generateMetadata({
  params,
}: ClientRegisterPageProps): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "Account" });

  return {
    title: `${t("register_title")} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

export default async function ClientRegisterPage({
  params,
}: ClientRegisterPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const user = await getSessionUser();

  if (user !== null) {
    redirect(homePathFor(user, locale));
  }

  const t = await getTranslations({ locale, namespace: "Account" });

  return (
    <AuthShell
      eyebrow={t("eyebrow")}
      title={t("register_title")}
      intro={t("register_intro")}
      footer={
        <Link
          href={`/${locale}`}
          className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
        >
          {t("back_home")}
        </Link>
      }
    >
      <ClientRegisterForm />
    </AuthShell>
  );
}
