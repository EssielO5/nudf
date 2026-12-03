import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { redirect } from "next/navigation";
import type {
  RestaurantMenuResponse,
  RestaurantOnboarding,
  RestaurantPlansResponse,
  RestaurantProfile,
  RestaurantStatsResponse,
  RestaurantSubscription,
} from "@nudf/shared-types";
import { AuthShell } from "@/components/auth/auth-shell";
import { LogoutButton } from "@/components/auth/logout-button";
import { DemoBanner } from "@/components/demo-banner";
import { ResendVerification } from "@/components/auth/resend-verification";
import { homePathFor } from "@/lib/account-route";
import { getSessionUser } from "@/lib/auth-server";
import { getMyMenu } from "@/lib/menu-server";
import { getMyOnboarding } from "@/lib/onboarding-server";
import { getMyPlans } from "@/lib/plans-server";
import { getMyProfile } from "@/lib/profile-server";
import { getMyStats } from "@/lib/stats-server";
import { getMySubscription } from "@/lib/subscription-server";
import { authMetadata } from "../auth/auth-metadata";
import { RestaurantDashboard } from "./dashboard";
import { MenuManager } from "./menu-manager";
import { OnboardingForm } from "./onboarding-form";
import { OnboardingStatus } from "./onboarding-status";
import { PlanPicker } from "./plan-picker";
import { ProfileForm } from "./profile-form";
import { RestaurantPhotos } from "./restaurant-photos";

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
 * Espace du restaurateur connecté (tickets #59, #60, #61, #62 et #64).
 *
 * Le tableau de bord est le point d'entrée quotidien : état de la fiche,
 * fraîcheur du menu, agrégats et plan du pilote, avec les actions rapides. Le
 * lien magique signé reste disponible séparément pour la vérification
 * quotidienne (ADR-010).
 *
 * Tant que l'email n'est pas vérifié, l'onboarding est bloqué. Une fois
 * vérifié, un restaurateur sans fiche voit le formulaire de soumission ; un
 * restaurateur avec une fiche voit son tableau de bord, son statut, sa fiche
 * et son menu. Un admin trouve le lien vers la validation des restaurants.
 */
export default async function RestaurateurPage({
  params,
}: RestaurateurPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  if (user.role !== "restaurant" && user.role !== "admin") {
    redirect(homePathFor(user, locale));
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

  const isRestaurateur = user.role === "restaurant";
  const title = !user.email_verified
    ? t("pending_title")
    : isRestaurateur
      ? t("dashboard_title")
      : t("account_title");
  const intro = !user.email_verified
    ? t("pending_body")
    : isRestaurateur
      ? t("dashboard_intro")
      : t("account_intro");

  let onboarding: RestaurantOnboarding | null = null;
  let profile: RestaurantProfile | null = null;
  let menu: RestaurantMenuResponse | null = null;
  let stats: RestaurantStatsResponse | null = null;
  let subscription: RestaurantSubscription | null = null;
  let plans: RestaurantPlansResponse | null = null;

  if (isRestaurateur && user.email_verified) {
    onboarding = await getMyOnboarding();

    if (onboarding !== null) {
      // Une fiche désactivée n'expose pas ses statistiques (invariant #48),
      // mais son propriétaire garde l'accès à sa fiche, à son menu et à son
      // plan. Le plan vient de l'API, jamais d'un libellé en dur (#85).
      const statsRequest = onboarding.is_active
        ? getMyStats("7d")
        : Promise.resolve(null);
      const [nextProfile, nextMenu, nextStats] = await Promise.all([
        getMyProfile(),
        getMyMenu(),
        statsRequest,
      ]);

      profile = nextProfile;
      menu = nextMenu;
      stats = nextStats;
      // `stats.plan` porte déjà le plan quand la fiche est active : une seule
      // requête suffit. L'endpoint d'abonnement sert de repli pour une fiche
      // inactive, dont les statistiques sont masquées.
      subscription = nextStats === null ? await getMySubscription() : null;
      // Les offres ne sont proposées à la souscription qu'en mode démo.
      const nextPlans = await getMyPlans();

      plans = nextPlans.demo_mode ? nextPlans : null;
    }
  }

  return (
    <>
      <DemoBanner locale={locale} />
      <AuthShell
        eyebrow={t("eyebrow")}
        title={title}
        intro={intro}
        footer={<LogoutButton />}
        width="wide"
      >
        {user.email_verified ? (
          <div className="flex flex-col gap-8">
            {isRestaurateur ? (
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
                      defaultEmail={user.email ?? ""}
                    />
                  </div>
                </section>
              ) : profile !== null && menu !== null ? (
                <>
                  <RestaurantDashboard
                    locale={locale}
                    profile={profile}
                    menu={menu}
                    stats={stats}
                    subscription={subscription}
                  />

                  {plans !== null ? (
                    <PlanPicker
                      plans={plans.plans}
                      currentPlanCode={
                        stats?.plan.code ?? subscription?.plan.code ?? "free"
                      }
                    />
                  ) : null}

                  <section
                    aria-labelledby="onboarding-status-title"
                    className="border-t border-border pt-6"
                  >
                    <h2
                      id="onboarding-status-title"
                      className="mb-3 font-display text-2xl font-bold text-foreground"
                    >
                      {restaurantT("onboarding_title")}
                    </h2>
                    <OnboardingStatus locale={locale} restaurant={onboarding} />
                  </section>

                  <section
                    id="profile"
                    aria-labelledby="profile-form-title"
                    className="scroll-mt-24 border-t border-border pt-6"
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

                  <div className="border-t border-border pt-6">
                    <RestaurantPhotos restaurant={profile} />
                  </div>

                  <section
                    id="menu"
                    aria-labelledby="menu-manager-title"
                    className="scroll-mt-24 border-t border-border pt-6"
                  >
                    <MenuManager locale={locale} menu={menu} />
                  </section>
                </>
              ) : null
            ) : null}

            {user.role === "admin" ? (
              <Link
                href={`/${locale}/admin/restaurants`}
                className="inline-flex min-h-11 items-center border border-primary bg-primary px-4 font-semibold text-primary-foreground"
              >
                {t("admin_link")}
              </Link>
            ) : null}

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
              {t("pending_email", { email: user.email ?? "" })}
            </p>
            <ResendVerification loggedIn />
          </div>
        )}
      </AuthShell>
    </>
  );
}
