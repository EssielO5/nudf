import Link from "next/link";
import { getTranslations } from "next-intl/server";
import type {
  RestaurantMenuResponse,
  RestaurantProfile,
  RestaurantStatsPlan,
  RestaurantStatsResponse,
  RestaurantSubscription,
  SubscriptionStatus,
} from "@nudf/shared-types";
import { formatCount, formatPriceFcfa } from "@/lib/format";
import { ONBOARDING_STATUS_TONE } from "@/lib/onboarding-status";
import { DashboardActions } from "./dashboard-actions";

interface RestaurantDashboardProps {
  locale: string;
  profile: RestaurantProfile;
  menu: RestaurantMenuResponse;
  stats: RestaurantStatsResponse | null;
  subscription: RestaurantSubscription | null;
}

/**
 * Tons du statut d'abonnement (ADR-033). Le statut vient du serveur ; l'écran
 * ne fait que choisir une couleur et un libellé.
 */
const PLAN_STATUS_TONE: Record<SubscriptionStatus, string> = {
  trialing: "border-primary/40 bg-primary/10 text-primary",
  active: "border-primary/40 bg-primary/10 text-primary",
  past_due: "border-destructive/40 bg-destructive/10 text-destructive",
  cancelled: "border-border bg-accent/10 text-muted-foreground",
  expired: "border-border bg-accent/10 text-muted-foreground",
};

interface StatCardProps {
  label: string;
  value: string;
  testId: string;
}

function StatCard({ label, value, testId }: StatCardProps): React.JSX.Element {
  return (
    <div className="min-w-0 border border-border bg-background p-4">
      <dt className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
        {label}
      </dt>
      <dd
        data-testid={testId}
        className="mt-1 font-display text-3xl font-bold tabular-nums text-foreground"
      >
        {value}
      </dd>
    </div>
  );
}

/**
 * Tableau de bord du restaurateur connecté (tickets #64 et #85).
 *
 * Il rassemble l'état de la fiche, la fraîcheur du menu, les quatre agrégats
 * du pilote et le plan courant. Les actions rapides vivent dans un îlot client
 * pour confirmer le menu sans repasser par le lien magique.
 */
export async function RestaurantDashboard({
  locale,
  profile,
  menu,
  stats,
  subscription,
}: RestaurantDashboardProps): Promise<React.JSX.Element> {
  const t = await getTranslations({ locale, namespace: "Restaurateur" });
  const statusLabels = await getTranslations({
    locale,
    namespace: "Onboarding",
  });

  // Le serveur reste la source : le plan vient des statistiques quand elles
  // sont disponibles, sinon de l'endpoint d'abonnement (fiche inactive).
  const plan: RestaurantStatsPlan | null =
    stats?.plan ??
    (subscription === null
      ? null
      : {
          ...subscription.plan,
          billing: subscription.billing,
          status: subscription.status,
        });
  const priceLabel =
    plan === null
      ? ""
      : plan.is_free
        ? t("dashboard_plan_price_free")
        : plan.period === "none"
          ? formatPriceFcfa(plan.price)
          : `${formatPriceFcfa(plan.price)} ${t(`dashboard_plan_period_${plan.period}`)}`;

  const totals = stats?.totals ?? null;
  const noActivity =
    totals !== null &&
    totals.views === 0 &&
    totals.clicks === 0 &&
    totals.orders === 0 &&
    totals.revenue === 0;

  // Le serveur reste la source : le tableau de bord ne recalcule ni la
  // visibilité publique ni l'âge du menu.
  const menuUpdatedAt =
    stats?.restaurant.menu_updated_at ?? menu.menu_updated_at;
  const freshnessDays =
    stats?.restaurant.freshness_days ?? menu.freshness_days;

  return (
    <div className="flex flex-col gap-6" data-testid="restaurant-dashboard">
      <section
        aria-labelledby="dashboard-restaurant-title"
        className="border border-border bg-card p-4 sm:p-5"
      >
        <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
          <div className="min-w-0">
            <p className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
              {t("dashboard_restaurant_title")}
            </p>
            <h2
              id="dashboard-restaurant-title"
              className="mt-1 break-words font-display text-2xl font-bold text-foreground"
            >
              {profile.name}
            </h2>
            <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
              {t(`status_${profile.onboarding_status}_body`)}
            </p>
          </div>

          <div className="flex shrink-0 flex-col items-start gap-2 sm:items-end">
            <span
              className={`inline-flex border px-2 py-1 text-sm font-bold ${ONBOARDING_STATUS_TONE[profile.onboarding_status]}`}
            >
              {statusLabels(`status_${profile.onboarding_status}`)}
            </span>
            <span
              data-testid="dashboard-visibility"
              className="text-xs font-semibold text-muted-foreground"
            >
              {profile.is_public
                ? t("dashboard_visibility_public")
                : t("dashboard_visibility_private")}
            </span>
            {profile.is_public ? (
              <Link
                href={`/${locale}/restaurants/${profile.slug}`}
                className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline-offset-4 hover:underline"
              >
                {t("public_link")}
              </Link>
            ) : null}
          </div>
        </div>
      </section>

      <section aria-labelledby="dashboard-stats-title">
        <div className="flex flex-wrap items-baseline justify-between gap-2">
          <h2
            id="dashboard-stats-title"
            className="font-display text-2xl font-bold text-foreground"
          >
            {t("stats_title")}
          </h2>
          <p className="text-xs font-bold uppercase tracking-[0.08em] text-muted-foreground">
            {t("dashboard_stats_period")}
          </p>
        </div>

        {totals === null ? (
          <p
            data-testid="dashboard-stats-unavailable"
            className="mt-3 border border-border bg-background p-4 text-sm leading-relaxed text-muted-foreground"
          >
            {t("dashboard_stats_unavailable")}
          </p>
        ) : (
          <>
            <dl className="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
              <StatCard
                label={t("views")}
                value={formatCount(totals.views)}
                testId="dashboard-views"
              />
              <StatCard
                label={t("clicks")}
                value={formatCount(totals.clicks)}
                testId="dashboard-clicks"
              />
              <StatCard
                label={t("orders")}
                value={formatCount(totals.orders)}
                testId="dashboard-orders"
              />
              <StatCard
                label={t("revenue")}
                value={formatPriceFcfa(totals.revenue)}
                testId="dashboard-revenue"
              />
            </dl>

            {noActivity ? (
              <div
                data-testid="dashboard-empty"
                role="status"
                className="mt-3 border border-accent/50 bg-accent/10 p-4"
              >
                <p className="font-display text-lg font-bold text-foreground">
                  {t("dashboard_empty_title")}
                </p>
                <p className="mt-1 text-sm leading-relaxed text-foreground">
                  {t("dashboard_empty_body")}
                </p>
              </div>
            ) : null}
          </>
        )}

        <p className="mt-2 text-xs leading-relaxed text-muted-foreground">
          {t("dashboard_stats_hint")}
        </p>
      </section>

      <DashboardActions
        initialMenuUpdatedAt={menuUpdatedAt}
        initialFreshnessDays={freshnessDays}
      />

      <section
        aria-labelledby="dashboard-orders-title"
        className="border border-primary/40 bg-primary/5 p-4 sm:p-5"
      >
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2
              id="dashboard-orders-title"
              className="font-display text-2xl font-bold text-foreground"
            >
              {t("orders_dashboard_title")}
            </h2>
            <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
              {t("orders_dashboard_body")}
            </p>
          </div>
          <Link
            href={`/${locale}/restaurateur/commandes`}
            className="inline-flex min-h-11 shrink-0 items-center bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
          >
            {t("orders_dashboard_link")}
          </Link>
        </div>
      </section>

      {/* Le plan vient de l'API, jamais d'un libellé en dur (#70, #85). */}
      {plan === null ? null : (
        <section
          aria-labelledby="dashboard-plan-title"
          className="border border-border bg-card p-4 sm:p-5"
        >
          <div className="flex flex-wrap items-baseline justify-between gap-2">
            <h2
              id="dashboard-plan-title"
              className="font-display text-2xl font-bold text-foreground"
            >
              {t("dashboard_plan_title")}
            </h2>
            <span
              data-testid="dashboard-plan-status"
              className={`inline-flex border px-2 py-1 text-xs font-bold ${PLAN_STATUS_TONE[plan.status]}`}
            >
              {t(`dashboard_plan_status_${plan.status}`)}
            </span>
          </div>
          <div className="mt-2 flex flex-wrap items-baseline gap-x-3 gap-y-1">
            <p
              data-testid="dashboard-plan"
              className="font-display text-xl font-bold text-foreground"
            >
              {plan.name}
            </p>
            <span
              data-testid="dashboard-plan-price"
              className="inline-flex border border-primary/40 bg-primary/10 px-2 py-1 text-xs font-bold text-primary"
            >
              {priceLabel}
            </span>
          </div>
          <p
            data-testid="dashboard-plan-billing"
            className="mt-2 text-sm leading-relaxed text-muted-foreground"
          >
            {t("dashboard_plan_no_billing")}
          </p>
          <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
            {t("dashboard_plan_readonly")}
          </p>
        </section>
      )}
    </div>
  );
}
