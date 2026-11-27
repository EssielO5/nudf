import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { redirect } from "next/navigation";
import { AuthShell } from "@/components/auth/auth-shell";
import { homePathFor } from "@/lib/account-route";
import { getSessionUser } from "@/lib/auth-server";
import { authMetadata } from "../auth-metadata";
import { RegisterForm } from "./register-form";

interface RegisterPageProps {
  params: Promise<{ locale: string }>;
}

export async function generateMetadata({
  params,
}: RegisterPageProps): Promise<Metadata> {
  const { locale } = await params;

  return authMetadata(locale, "register_title");
}

export default async function RegisterPage({
  params,
}: RegisterPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const user = await getSessionUser();

  if (user !== null) {
    redirect(homePathFor(user, locale));
  }

  const t = await getTranslations({ locale, namespace: "Auth" });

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
      <RegisterForm />
    </AuthShell>
  );
}
