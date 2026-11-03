import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { buttonVariants } from "@/components/ui/button";
import { cn } from "@/lib/utils";

export default async function NotFound(): Promise<React.JSX.Element> {
  const t = await getTranslations("NotFound");

  return (
    <main className="container flex min-h-[50vh] flex-col items-center justify-center gap-4 py-16 text-center">
      <h1 className="text-2xl font-bold">{t("title")}</h1>
      <p className="max-w-prose text-muted-foreground">{t("message")}</p>
      <Link href="/fr" className={cn(buttonVariants())}>
        {t("home")}
      </Link>
    </main>
  );
}
