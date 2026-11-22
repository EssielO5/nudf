import Link from "next/link";
import { getLocale, getTranslations } from "next-intl/server";
import { FoodErrorIllustration } from "@/components/food-error-illustration";
import { buttonVariants } from "@/components/ui/button";
import { cn } from "@/lib/utils";

export default async function NotFound(): Promise<React.JSX.Element> {
  const t = await getTranslations("NotFound");
  const locale = await getLocale();

  return (
    <main className="container flex min-h-[60vh] max-w-xl flex-col items-center justify-center gap-5 py-16 text-center">
      <FoodErrorIllustration />
      <h1 className="max-w-lg text-balance font-display text-3xl font-bold leading-tight sm:text-4xl">
        {t("title")}
      </h1>
      <p className="max-w-prose text-sm leading-relaxed text-muted-foreground">
        {t("message")}
      </p>
      <Link
        href={`/${locale}/restaurants`}
        className={cn(buttonVariants({ size: "lg" }))}
      >
        {t("home")}
      </Link>
    </main>
  );
}
