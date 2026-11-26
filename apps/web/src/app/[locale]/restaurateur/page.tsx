import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { redirect } from "next/navigation";
import type {
  RestaurantMenuResponse,
  RestaurantOnboarding,
  RestaurantProfile,
} from "@nudf/shared-types";
import { AuthShell } from "@/components/auth/auth-shell";
import { LogoutButton } from "@/components/auth/logout-button";
import { ResendVerification } from "@/components/auth/resend-verification";
import { getSessionUser } from "@/lib/auth-server";
import { getMyMenu } from "@/lib/menu-server";
import { getMyOnboarding } from "@/lib/onboarding-server";
import { getMyProfile } from "@/lib/profile-server";
import { authMetadata } from "../auth/auth-metadata";
import { MenuManager } from "./menu-manager";
import { OnboardingForm } from "./onboarding-form";
import { OnboardingStatus } from "./onboarding-status";
import { ProfileForm } from "./profile-form";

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
 * Accueil du compte restaurateur (tickets #59, #60).
 *
 * Tant que l'email n'est pas vérifié, l'onboarding est bloqué. Une fois
 * vérifié, un restaurateur sans fiche voit le formulaire de soumission ; un
 * restaurateur avec une fiche voit son statut et le motif d'un refus ou d'une
 * suspension. Un admin trouve le lien vers la validation des restaurants.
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
  const restaurantT = await getTranslations({
    locale,
    namespace: "Restaurateur",
  });
  const role =
    user.role === "restaurant"
      ? t("role_restaurant")
      : user.role === "admin"
        ? t("role_admin")
        : t("role_client");

  let onboarding: RestaurantOnboarding | null = null;
  let profile: RestaurantProfile | null = null;
  let menu: RestaurantMenuResponse | null = null;

  if (user.role === "restaurant" && user.email_verified) {
    onboarding = await getMyOnboarding();

    if (onboarding !== null) {
      [profile, menu] = await Promise.all([getMyProfile(), getMyMenu()]);
    }
  }

  return (
    <AuthShell
      eyebrow={t("eyebrow")}
      title={user.email_verified ? t("account_title") : t("pending_title")}
      intro={user.email_verified ? t("account_intro") : t("pending_body")}
      footer={<LogoutButton />}
    >
      {user.email_verified ? (
        <div className="flex flex-col gap-6">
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

          {user.role === "restaurant" ? (
            onboarding === null ? (
              <section aria-labelledby="onboarding-form-title">
                <h2
                  id="onboarding-form-title"
                  className="font-display text-2xl font-bold text-foreground"
                >
                  {restaurantT("onboarding_title")}
                </h2>
                <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                  {restaurantT("onboarding_intro")}
                </p>
                <div className="mt-4">
                  <OnboardingForm
                    defaultPhone={user.phone ?? ""}
                    defaultEmail={user.email}
                  />
                </div>
              </section>
            ) : (
              <div className="flex flex-col gap-8">
                <section aria-labelledby="onboarding-status-title">
                  <h2
                    id="onboarding-status-title"
                    className="mb-3 font-display text-2xl font-bold text-foreground"
                  >
                    {restaurantT("onboarding_title")}
                  </h2>
                  <OnboardingStatus locale={locale} restaurant={onboarding} />
                </section>

                {profile === null ? null : (
                  <section
                    aria-labelledby="profile-form-title"
                    className="border-t border-border pt-6"
                  >
                    <h2
                      id="profile-form-title"
                      className="font-display text-2xl font-bold text-foreground"
                    >
                      {restaurantT("profile_title")}
                    </h2>
                    <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                      {restaurantT("profile_intro")}
                    </p>
                    <div className="mt-4">
                      <ProfileForm restaurant={profile} />
                    </div>
                  </section>
                )}

                {menu === null ? null : (
                  <section className="border-t border-border pt-6">
                    <MenuManager locale={locale} menu={menu} />
                  </section>
                )}
              </div>
            )
          ) : null}

          {user.role === "admin" ? (
            <Link
              href={`/${locale}/admin/restaurants`}
              className="inline-flex min-h-11 items-center border border-primary bg-primary px-4 font-semibold text-primary-foreground"
            >
              {t("admin_link")}
            </Link>
          ) : null}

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
