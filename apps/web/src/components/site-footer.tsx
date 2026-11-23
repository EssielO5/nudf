import Link from "next/link";
import { getTranslations } from "next-intl/server";
import { legalPagePath, legalSlugs, type LegalSlug } from "@/lib/legal";

type FooterLegalKey =
  | "legal_notice"
  | "legal_privacy"
  | "legal_cookies"
  | "legal_terms";

/** Un libellé par slug : toute nouvelle page légale doit en déclarer un. */
const LEGAL_LABEL_KEYS: Record<LegalSlug, FooterLegalKey> = {
  "mentions-legales": "legal_notice",
  confidentialite: "legal_privacy",
  cookies: "legal_cookies",
  "conditions-utilisation": "legal_terms",
};

export async function SiteFooter(): Promise<React.JSX.Element> {
  const t = await getTranslations("Footer");
  const year = new Date().getFullYear();
  const legalLinks = legalSlugs.map((slug) => ({
    href: legalPagePath(slug),
    label: t(LEGAL_LABEL_KEYS[slug]),
  }));

  return (
    <footer className="bg-primary text-primary-foreground">
      <div className="container flex flex-col gap-5 py-7 text-sm">
        <div className="flex flex-col gap-1 text-primary-foreground/70">
          <p>
            © {year} Nùdutin - {t("tagline")}.
          </p>
          <a
            href="mailto:contact@nudutin.com"
            className="inline-flex min-h-11 w-fit items-center text-primary-foreground underline decoration-primary-foreground/30 underline-offset-4 hover:decoration-primary-foreground"
          >
            contact@nudutin.com
          </a>
        </div>

        <nav
          aria-labelledby="footer-legal-title"
          className="border-t border-primary-foreground/20 pt-4"
        >
          <h2
            id="footer-legal-title"
            className="text-xs font-bold uppercase tracking-wide text-primary-foreground/80"
          >
            {t("legal_nav")}
          </h2>
          <ul className="mt-1 flex flex-wrap gap-x-5">
            {legalLinks.map((link) => (
              <li key={link.href}>
                <Link
                  href={link.href}
                  className="inline-flex min-h-11 items-center underline decoration-primary-foreground/40 underline-offset-4 hover:decoration-primary-foreground"
                >
                  {link.label}
                </Link>
              </li>
            ))}
          </ul>
        </nav>
      </div>
    </footer>
  );
}
