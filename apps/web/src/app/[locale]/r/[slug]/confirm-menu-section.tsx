"use client";

import { RefreshCw } from "lucide-react";
import { useTranslations } from "next-intl";

export type ConfirmMenuState = "idle" | "pending" | "success" | "error";

interface ConfirmMenuSectionProps {
  state: ConfirmMenuState;
  onConfirm: () => void;
}

/** Bouton « Confirmer le menu » et son état : jamais optimiste. */
export function ConfirmMenuSection({
  state,
  onConfirm,
}: ConfirmMenuSectionProps): React.JSX.Element {
  const t = useTranslations("Restaurateur");

  return (
    <section
      aria-labelledby="freshness-title"
      aria-busy={state === "pending"}
      className="mt-6 border border-border bg-card p-4"
    >
      <h2
        id="freshness-title"
        className="font-display text-xl font-bold"
      >
        {t("freshness_title")}
      </h2>

      <button
        type="button"
        onClick={onConfirm}
        disabled={state === "pending"}
        className="mt-3 inline-flex min-h-11 items-center justify-center gap-2 bg-primary px-4 text-sm font-bold text-primary-foreground transition-colors hover:bg-primary/90 disabled:cursor-wait disabled:opacity-70"
      >
        <RefreshCw size={16} aria-hidden="true" />
        {state === "pending" ? t("confirming") : t("confirm")}
      </button>

      {state === "success" ? (
        <p role="status" className="mt-3 text-sm font-bold text-primary">
          {t("confirm_success")}
        </p>
      ) : null}
      {state === "error" ? (
        <p role="alert" className="mt-3 text-sm font-bold text-secondary">
          {t("confirm_error")}
        </p>
      ) : null}
    </section>
  );
}
