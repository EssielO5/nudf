import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { redirect } from "next/navigation";
import { AuthShell } from "@/components/auth/auth-shell";
import { LogoutButton } from "@/components/auth/logout-button";
import { ResendVerification } from "@/components/auth/resend-verification";
import { getSessionUser } from "@/lib/auth-server";
import { authMetadata } from "../auth/auth-metadata";

interface RestaurateurPageProps {
  params: Promise<{ locale: string }>;
}

export async function generateMetadata({
  params,
}: RestaurateurPageProps): Promise<Metadata> {
  const { locale } = await params;

  return authMetadata(locale, "account_title");
}

/**
 * Accueil du compte restaurateur (ticket #59).
 *
 * Tant que l'email n'est pas vérifié, l'onboarding est bloqué : seul le
 * renvoi du lien et la déconnexion sont proposés. Une fois vérifié, le compte
 * affiche son état ; les écrans de fiche, horaires et menu arrivent avec les
 * tickets suivants du lot 3.
 */
export default async function RestaurateurPage({
  params,
}: RestaurateurPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  const t = await getTranslations({ locale, namespace: "Auth" });
  const role =
    user.role === "restaurant"
      ? t("role_restaurant")
      : user.role === "admin"
        ? t("role_admin")
        : t("role_client");

  return (
    <AuthShell
      eyebrow={t("eyebrow")}
      title={user.email_verified ? t("account_title") : t("pending_title")}
      intro={user.email_verified ? t("account_intro") : t("pending_body")}
      footer={<LogoutButton />}
    >
      {user.email_verified ? (
        <div className="flex flex-col gap-5">
          <dl className="divide-y divide-border border border-border">
            <div className="flex items-baseline justify-between gap-4 p-3">
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("account_name")}
              </dt>
              <dd className="text-sm font-semibold text-foreground">{user.name}</dd>
            </div>
            <div className="flex items-baseline justify-between gap-4 p-3">
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("account_email")}
              </dt>
              <dd className="break-all text-right text-sm font-semibold text-foreground">
                {user.email}
              </dd>
            </div>
            <div className="flex items-baseline justify-between gap-4 p-3">
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("account_phone")}
              </dt>
              <dd className="text-sm font-semibold text-foreground">
                {user.phone ?? t("account_missing")}
              </dd>
            </div>
            <div className="flex items-baseline justify-between gap-4 p-3">
              <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
                {t("account_role")}
              </dt>
              <dd className="text-sm font-semibold text-foreground">{role}</dd>
            </div>
          </dl>
          <p className="text-sm leading-relaxed text-muted-foreground">
            {t("account_next_step")}
          </p>
          <Link
            href={`/${locale}`}
            className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline"
          >
            {t("back_home")}
          </Link>
        </div>
      ) : (
        <div className="flex flex-col gap-5">
          <p className="border border-accent/50 bg-accent/10 p-3 text-sm leading-relaxed text-foreground">
            {t("pending_email", { email: user.email })}
          </p>
          <ResendVerification loggedIn />
        </div>
      )}
    </AuthShell>
  );
}
