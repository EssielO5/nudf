import { getTranslations } from "next-intl/server";

export async function SiteFooter(): Promise<React.JSX.Element> {
  const t = await getTranslations("Footer");
  const year = new Date().getFullYear();

  return (
    <footer className="border-t">
      <div className="container flex flex-col gap-1 py-6 text-sm text-muted-foreground">
        <p>
          © {year} Nùdutin — {t("tagline")} {t("rights")}
        </p>
        <a href="mailto:contact@nudutin.com">contact@nudutin.com</a>
      </div>
    </footer>
  );
}
