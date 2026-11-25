import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { AuthShell } from "@/components/auth/auth-shell";
import { firstQuery } from "@/lib/search-params";
import { authMetadata } from "../auth-metadata";
import { ResetPasswordForm } from "./reset-password-form";

interface ResetPasswordPageProps {
  params: Promise<{ locale: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}

export async function generateMetadata({
  params,
}: ResetPasswordPageProps): Promise<Metadata> {
  const { locale } = await params;

  return authMetadata(locale, "reset_title");
}

export default async function ResetPasswordPage({
  params,
  searchParams,
}: ResetPasswordPageProps): Promise<React.JSX.Element> {
  const [{ locale }, query] = await Promise.all([params, searchParams]);
  const t = await getTranslations({ locale, namespace: "Auth" });
  const token = firstQuery(query.token) ?? "";
  const email = firstQuery(query.email) ?? "";

  return (
    <AuthShell
      eyebrow={t("eyebrow")}
      title={t("reset_title")}
      intro={t("reset_intro")}
    >
      <ResetPasswordForm token={token} email={email} />
    </AuthShell>
  );
}
