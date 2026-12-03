"use client";

import { useState } from "react";
import Link from "next/link";
import { useTranslations } from "next-intl";
import type { AdminErrorEvent } from "@nudf/shared-types";
import { Button } from "@/components/ui/button";
import { ErrorEventFields } from "@/components/admin/error-event-fields";
import { revealAdminError } from "@/lib/admin-errors-client";
import { formatDateTime } from "@/lib/format";
import { orderErrorMessage } from "@/lib/order-client";

interface AdminErrorDetailScreenProps {
  locale: string;
  initial: AdminErrorEvent;
}

interface Notice {
  kind: "success" | "error";
  text: string;
}

/**
 * Détail admin d'une erreur (ticket #58).
 *
 * Le serveur rend le détail masqué. La révélation du contexte et de la trace
 * est une action explicite, journalisée côté API avant la réponse ; l'écran
 * n'offre aucune action de suppression ni de modification.
 */
export function AdminErrorDetailScreen({
  locale,
  initial,
}: AdminErrorDetailScreenProps): React.JSX.Element {
  const t = useTranslations("AdminErrors");
  const [event, setEvent] = useState(initial);
  const [pending, setPending] = useState(false);
  const [notice, setNotice] = useState<Notice | null>(null);

  async function handleReveal(): Promise<void> {
    if (pending) {
      return;
    }

    setPending(true);
    setNotice(null);

    try {
      setEvent(await revealAdminError(event.id));
      setNotice({ kind: "success", text: t("reveal_success") });
    } catch (error: unknown) {
      setNotice({
        kind: "error",
        text: orderErrorMessage(error, t("reveal_error")),
      });
    } finally {
      setPending(false);
    }
  }

  const canReveal = !event.revealed && (event.has_request || event.has_trace);
  const factClass = "flex flex-col gap-0.5";

  return (
    <main className="container flex flex-col gap-6 py-8 md:py-12">
      <Link
        href={`/${locale}/admin/erreurs`}
        className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
      >
        {t("back_to_list")}
      </Link>

      <header className="flex flex-col gap-2">
        <h1 className="font-display text-3xl font-extrabold text-foreground">
          {t("detail_title", { id: event.id })}
        </h1>
        <p className="text-sm text-muted-foreground">
          {event.occurred_at === null
            ? ""
            : formatDateTime(event.occurred_at, locale)}
          {" · "}
          {t(`level_${event.level}`)}
        </p>
      </header>

      <section
        aria-label={t("summary_title")}
        className="grid gap-3 border border-border bg-card p-4 text-sm sm:grid-cols-2"
      >
        <p className={factClass}>
          <span className="font-bold">{t("field_type")}</span>
          <span className="font-mono text-xs">{event.type}</span>
        </p>
        <p className={factClass}>
          <span className="font-bold">{t("field_exception")}</span>
          <span className="break-all font-mono text-xs">{event.exception}</span>
        </p>
        <p className={factClass}>
          <span className="font-bold">{t("field_location")}</span>
          <span className="break-all font-mono text-xs">
            {event.file ?? "-"}
            {event.line === null ? "" : `:${event.line}`}
          </span>
        </p>
        <p className={factClass}>
          <span className="font-bold">{t("field_request_id")}</span>
          <span className="break-all font-mono text-xs">
            {event.request_id ?? "-"}
          </span>
        </p>
        <p className={factClass}>
          <span className="font-bold">{t("field_user")}</span>
          <span className="font-mono text-xs">{event.user_id ?? "-"}</span>
        </p>
        <p className={factClass}>
          <span className="font-bold">{t("field_fingerprint")}</span>
          <span className="break-all font-mono text-xs">
            {event.fingerprint}
          </span>
        </p>
      </section>

      <section className="border border-border bg-card p-4">
        <ErrorEventFields
          event={event}
          labels={{
            message: t("field_message"),
            url: t("field_url"),
            request: t("field_request"),
            trace: t("field_trace"),
            masked: t("masked"),
            none: t("none"),
          }}
        />

        {canReveal ? (
          <div className="mt-4 flex flex-col gap-2">
            <p className="text-sm text-muted-foreground">{t("reveal_hint")}</p>
            <div>
              <Button
                type="button"
                onClick={() => void handleReveal()}
                disabled={pending}
              >
                {pending ? t("reveal_pending") : t("reveal_action")}
              </Button>
            </div>
          </div>
        ) : null}

        {notice !== null ? (
          <p
            role={notice.kind === "error" ? "alert" : "status"}
            className={`mt-4 border-l-2 pl-3 text-sm ${notice.kind === "error" ? "border-red-600 text-red-900" : "border-primary text-foreground"}`}
          >
            {notice.text}
          </p>
        ) : null}
      </section>
    </main>
  );
}
