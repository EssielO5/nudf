import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { AuthShell } from "@/components/auth/auth-shell";
import { ResendVerification } from "@/components/auth/resend-verification";
import { getSessionUser } from "@/lib/auth-server";
import { firstQuery } from "@/lib/search-params";
import { authMetadata } from "../auth-metadata";

interface VerifyEmailPageProps {
  params: Promise<{ locale: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}

export async function generateMetadata({
  params,
}: VerifyEmailPageProps): Promise<Metadata> {
  const { locale } = await params;

  return authMetadata(locale, "verify_title");
}

/**
 * Page de vérification (ticket #59).
 *
 * Le lien email frappe directement l'API signée, qui vérifie puis redirige
 * ici avec `status=verified`. Un utilisateur connecté peut renvoyer l'email ;
 * un visiteur non connecté reçoit les instructions pour ouvrir le lien.
 */
export default async function VerifyEmailPage({
  params,
  searchParams,
}: VerifyEmailPageProps): Promise<React.JSX.Element> {
  const [{ locale }, query] = await Promise.all([params, searchParams]);
  const t = await getTranslations({ locale, namespace: "Auth" });
  const user = await getSessionUser();
  const verified =
    firstQuery(query.status) === "verified" || user?.email_verified === true;

  return (
    <AuthShell
      eyebrow={t("eyebrow")}
      title={verified ? t("verify_success_title") : t("verify_title")}
      intro={verified ? t("verify_success_body") : t("verify_intro")}
      footer={
        <Link
          href={`/${locale}/auth/login`}
          className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
        >
          {t("back_login")}
        </Link>
      }
    >
      {verified ? (
        <Link
          href={`/${locale}/restaurateur`}
          className="inline-flex min-h-11 items-center bg-primary px-4 text-sm font-bold text-primary-foreground transition-colors hover:bg-secondary"
        >
          {t("verify_continue")}
        </Link>
      ) : (
        <div className="flex flex-col gap-4">
          {user === null || user.email === null ? null : (
            <p className="text-sm leading-relaxed text-muted-foreground">
              {t("verify_sent_to", { email: user.email })}
            </p>
          )}
          <ResendVerification loggedIn={user !== null} />
        </div>
      )}
    </AuthShell>
  );
}
