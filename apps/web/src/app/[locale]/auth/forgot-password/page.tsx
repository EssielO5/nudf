import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { AuthShell } from "@/components/auth/auth-shell";
import { authMetadata } from "../auth-metadata";
import { ForgotPasswordForm } from "./forgot-password-form";

interface ForgotPasswordPageProps {
  params: Promise<{ locale: string }>;
}

export async function generateMetadata({
  params,
}: ForgotPasswordPageProps): Promise<Metadata> {
  const { locale } = await params;

  return authMetadata(locale, "forgot_title");
}

export default async function ForgotPasswordPage({
  params,
}: ForgotPasswordPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "Auth" });

  return (
    <AuthShell
      eyebrow={t("eyebrow")}
      title={t("forgot_title")}
      intro={t("forgot_intro")}
    >
      <ForgotPasswordForm />
    </AuthShell>
  );
}
