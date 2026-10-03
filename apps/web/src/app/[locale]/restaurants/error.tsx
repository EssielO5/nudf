"use client";

import { useTranslations } from "next-intl";
import { Button } from "@/components/ui/button";

interface RestaurantsErrorProps {
  reset: () => void;
}

export default function RestaurantsError({
  reset,
}: RestaurantsErrorProps): React.JSX.Element {
  const t = useTranslations("Error");

  return (
    <main className="container flex min-h-[50vh] flex-col items-center justify-center gap-4 py-16 text-center">
      <h1 className="text-2xl font-bold">{t("title")}</h1>
      <p className="max-w-prose text-muted-foreground">{t("message")}</p>
      <Button onClick={reset}>{t("retry")}</Button>
    </main>
  );
}
