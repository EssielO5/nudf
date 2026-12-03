import type { Metadata } from "next";
import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { notFound, redirect } from "next/navigation";
import type { ErrorLevel } from "@nudf/shared-types";
import { Pagination } from "@/components/pagination";
import { ApiClientError } from "@/lib/api-client";
import { getAdminErrors } from "@/lib/admin-errors-server";
import { getSessionUser } from "@/lib/auth-server";
import { formatDateTime } from "@/lib/format";

interface AdminErrorsPageProps {
  params: Promise<{ locale: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}

const LEVELS: readonly ErrorLevel[] = ["warning", "error", "critical"];

const LEVEL_CLASS: Record<ErrorLevel, string> = {
  warning: "border-amber-600 bg-amber-50 text-amber-900",
  error: "border-red-600 bg-red-50 text-red-900",
  critical: "border-red-900 bg-red-900 text-white",
};

function single(value: string | string[] | undefined): string | undefined {
  return typeof value === "string" ? value : undefined;
}

function text(value: string | undefined, max: number): string | undefined {
  const trimmed = value?.trim();

  return trimmed !== undefined && trimmed !== "" && trimmed.length <= max
    ? trimmed
    : undefined;
}

function dateParam(value: string | undefined): string | undefined {
  if (value === undefined || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
    return undefined;
  }

  const date = new Date(`${value}T00:00:00Z`);

  return Number.isNaN(date.getTime()) ||
    date.toISOString().slice(0, 10) !== value
    ? undefined
    : value;
}

function positiveInt(
  value: string | undefined,
  max: number,
): number | undefined {
  if (value === undefined) {
    return undefined;
  }

  const parsed = Number(value);

  return Number.isInteger(parsed) && parsed >= 1 && parsed <= max
    ? parsed
    : undefined;
}

export async function generateMetadata({
  params,
}: AdminErrorsPageProps): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "AdminErrors" });

  return {
    title: `${t("title")} - Nùdutin`,
    robots: { index: false, follow: false, nocache: true },
    referrer: "no-referrer",
  };
}

/**
 * Journal d'erreurs admin, en lecture seule (ticket #58).
 *
 * La liste ne porte ni contexte de requête ni trace : ils ne sont rendus que
 * par la révélation journalisée du détail. Message et URL sont des textes non
 * fiables, rendus comme du texte. L'API applique le rôle admin, la Policy,
 * l'audit et les quotas ; cette page ne fait que présenter.
 */
export default async function AdminErrorsPage({
  params,
  searchParams,
}: AdminErrorsPageProps): Promise<React.JSX.Element> {
  const { locale } = await params;
  const query = await searchParams;
  const rawLevel = single(query.level);
  const level = LEVELS.find((entry) => entry === rawLevel);
  const type = text(single(query.type), 120);
  const q = text(single(query.q), 200);
  const from = dateParam(single(query.from));
  const to = dateParam(single(query.to));
  const page = positiveInt(single(query.page), 10_000);

  const user = await getSessionUser();

  if (user === null) {
    redirect(`/${locale}/auth/login`);
  }

  if (user.role !== "admin") {
    notFound();
  }

  const t = await getTranslations({ locale, namespace: "AdminErrors" });

  let errors;

  try {
    errors = await getAdminErrors({
      level,
      type,
      q,
      from,
      to,
      page,
      perPage: 20,
    });
  } catch (error) {
    if (error instanceof ApiClientError && error.status === 403) {
      notFound();
    }

    throw error;
  }

  const paginationParams: Record<string, string> = {};

  if (level !== undefined) paginationParams.level = level;
  if (type !== undefined) paginationParams.type = type;
  if (q !== undefined) paginationParams.q = q;
  if (from !== undefined) paginationParams.from = from;
  if (to !== undefined) paginationParams.to = to;

  const inputClass =
    "min-h-11 border border-border bg-background px-3 text-sm font-normal text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2";
  const labelClass =
    "flex flex-col gap-1 text-sm font-semibold text-foreground";

  return (
    <main className="container flex flex-col gap-6 py-8 md:py-12">
      <header className="flex flex-col gap-2">
        <p className="text-xs font-bold uppercase tracking-[0.16em] text-secondary">
          {t("eyebrow")}
        </p>
        <h1 className="font-display text-3xl font-extrabold leading-tight text-foreground sm:text-4xl">
          {t("title")}
        </h1>
        <p className="max-w-3xl text-sm leading-relaxed text-muted-foreground">
          {t("intro")}
        </p>
        <p className="max-w-3xl border-l-2 border-primary pl-3 text-sm leading-relaxed text-foreground">
          {t("read_only_notice")}
        </p>
      </header>

      <form
        method="get"
        action={`/${locale}/admin/erreurs`}
        aria-labelledby="admin-errors-filters-title"
        className="border border-border bg-card p-4 sm:p-5"
      >
        <h2
          id="admin-errors-filters-title"
          className="font-display text-xl font-bold text-foreground"
        >
          {t("filters_title")}
        </h2>
        <div className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
          <label className={labelClass}>
            {t("filter_level_label")}
            <select
              name="level"
              defaultValue={level ?? ""}
              className={inputClass}
            >
              <option value="">{t("filter_level_all")}</option>
              {LEVELS.map((entry) => (
                <option key={entry} value={entry}>
                  {t(`level_${entry}`)}
                </option>
              ))}
            </select>
          </label>
          <label className={labelClass}>
            {t("filter_type_label")}
            <input
              type="text"
              name="type"
              maxLength={120}
              defaultValue={type ?? ""}
              className={inputClass}
            />
          </label>
          <label className={labelClass}>
            {t("filter_q_label")}
            <input
              type="search"
              name="q"
              maxLength={200}
              defaultValue={q ?? ""}
              className={inputClass}
            />
          </label>
          <label className={labelClass}>
            {t("filter_from_label")}
            <input
              type="date"
              name="from"
              defaultValue={from ?? ""}
              className={inputClass}
            />
          </label>
          <label className={labelClass}>
            {t("filter_to_label")}
            <input
              type="date"
              name="to"
              defaultValue={to ?? ""}
              className={inputClass}
            />
          </label>
          <div className="flex flex-wrap items-end gap-2">
            <button
              type="submit"
              className="inline-flex min-h-11 items-center border border-primary bg-primary px-4 text-sm font-bold text-primary-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("filter_submit")}
            </button>
            {/* Ancre native : même route avec d'autres search params, cf.
                pagination.tsx et vercel/next.js#83386. */}
            <a
              href={`/${locale}/admin/erreurs`}
              className="inline-flex min-h-11 items-center border border-border bg-background px-4 text-sm font-semibold text-foreground underline-offset-4 hover:bg-accent/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            >
              {t("filter_reset")}
            </a>
          </div>
        </div>
      </form>

      {errors.data.length === 0 ? (
        <section
          data-testid="admin-errors-empty"
          aria-labelledby="admin-errors-empty-title"
          className="border border-border bg-card p-6"
        >
          <h2
            id="admin-errors-empty-title"
            className="font-display text-2xl font-bold text-foreground"
          >
            {t("empty_title")}
          </h2>
          <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
            {t("empty_body")}
          </p>
        </section>
      ) : (
        <div className="overflow-x-auto border border-border bg-card">
          <table
            data-testid="admin-errors-table"
            className="w-full min-w-[56rem] border-collapse text-left text-sm"
          >
            <caption className="sr-only">{t("table_caption")}</caption>
            <thead>
              <tr className="border-b border-border bg-muted/60">
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_date")}
                </th>
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_level")}
                </th>
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_type")}
                </th>
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_message")}
                </th>
                <th scope="col" className="px-3 py-2 font-bold">
                  {t("col_action")}
                </th>
              </tr>
            </thead>
            <tbody>
              {errors.data.map((event) => (
                <tr
                  key={event.id}
                  data-testid="admin-error-row"
                  data-error-id={event.id}
                  className="border-b border-border last:border-b-0"
                >
                  <td className="whitespace-nowrap px-3 py-3 text-muted-foreground">
                    {event.occurred_at === null
                      ? ""
                      : formatDateTime(event.occurred_at, locale)}
                  </td>
                  <td className="px-3 py-3">
                    <span
                      className={`inline-flex min-h-8 items-center border px-2 text-xs font-bold ${LEVEL_CLASS[event.level]}`}
                    >
                      {t(`level_${event.level}`)}
                    </span>
                  </td>
                  <td className="px-3 py-3 font-mono text-xs">{event.type}</td>
                  <td className="max-w-md break-words px-3 py-3 font-mono text-xs">
                    {event.message.length > 160
                      ? `${event.message.slice(0, 160)}…`
                      : event.message}
                  </td>
                  <td className="px-3 py-3">
                    <Link
                      href={`/${locale}/admin/erreurs/${event.id}`}
                      prefetch={false}
                      aria-label={t("detail_link_aria", { id: event.id })}
                      className="inline-flex min-h-11 items-center font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                    >
                      {t("detail_link")}
                    </Link>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      <Pagination
        meta={errors.meta}
        basePath={`/${locale}/admin/erreurs`}
        params={paginationParams}
        prevLabel={t("pagination_prev")}
        nextLabel={t("pagination_next")}
        pageLabel={(current, pages) =>
          t("pagination_page", { page: current, pages })
        }
      />
    </main>
  );
}
