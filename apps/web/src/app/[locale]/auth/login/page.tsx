import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { redirect } from "next/navigation";
import { AuthShell } from "@/components/auth/auth-shell";
import { getSessionUser } from "@/lib/auth-server";
import { authMetadata } from "../auth-metadata";
import { LoginForm } from "./login-form";

interface LoginPageProps {
  params: Promise<{ locale: string }>;
}

export async function generateMetadata({
  params,
}: LoginPageProps): Promise<Metadata> {
  const { locale } = await params;

  return authMetadata(locale, "login_title");
}

export default async function LoginPage({
  params,
}: LoginPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const user = await getSessionUser();

  if (user !== null) {
    redirect(`/${locale}/restaurateur`);
  }

  const t = await getTranslations({ locale, namespace: "Auth" });

  return (
    <AuthShell
      eyebrow={t("eyebrow")}
      title={t("login_title")}
      intro={t("login_intro")}
      footer={
        <Link
          href={`/${locale}`}
          className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
        >
          {t("back_home")}
        </Link>
      }
    >
      <LoginForm />
    </AuthShell>
  );
}
