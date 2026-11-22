"use client";

import Link from "next/link";
import { useLocale, useTranslations } from "next-intl";
import { FoodErrorIllustration } from "@/components/food-error-illustration";
import { Button, buttonVariants } from "@/components/ui/button";
import { pickErrorVariant, type ErrorVariant } from "@/lib/error-variants";
import { cn } from "@/lib/utils";

interface RestaurantsErrorProps {
  error: Error & { digest?: string };
  reset: () => void;
}

/**
 * Page d'erreur de la liste (#47) : un accident de service se raconte avec
 * le ton du maquis, sans masquer la sortie. La variante est choisie par une
 * graine stable, jamais au hasard, pour rester identique au rendu client.
 */
export default function RestaurantsError({
  error,
  reset,
}: RestaurantsErrorProps): React.JSX.Element {
  const t = useTranslations("Error");
  const locale = useLocale();
  const variant = pickErrorVariant(error.digest ?? error.message);
  const messages = {
    sauce: t("message_sauce"),
    feu: t("message_feu"),
    couverts: t("message_couverts"),
  } satisfies Record<ErrorVariant, string>;

  return (
    <main className="container flex min-h-[60vh] max-w-xl flex-col items-center justify-center gap-5 py-16 text-center">
      <FoodErrorIllustration />
      <h1 className="max-w-lg text-balance font-display text-3xl font-bold leading-tight sm:text-4xl">
        {t("title")}
      </h1>
      <p className="max-w-prose text-sm leading-relaxed text-muted-foreground">
        {messages[variant]}
      </p>
      <div className="flex flex-wrap items-center justify-center gap-3">
        <Button onClick={reset} size="lg">
          {t("retry")}
        </Button>
        <Link
          href={`/${locale}/restaurants`}
          className={cn(buttonVariants({ variant: "outline", size: "lg" }))}
        >
          {t("back")}
        </Link>
      </div>
    </main>
  );
}
