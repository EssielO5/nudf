import { getTranslations } from "next-intl/server";

export async function SiteFooter(): Promise<React.JSX.Element> {
  const t = await getTranslations("Footer");
  const year = new Date().getFullYear();

  return (
    <footer className="bg-primary text-primary-foreground">
      <div className="container flex flex-col gap-1 py-7 text-sm text-primary-foreground/70">
        <p>
          © {year} Nùdutin - {t("tagline")}.
        </p>
        <a
          href="mailto:contact@nudutin.com"
          className="inline-flex min-h-11 w-fit items-center underline decoration-primary-foreground/30 underline-offset-4 hover:text-primary-foreground"
        >
          contact@nudutin.com
        </a>
      </div>
    </footer>
  );
}
