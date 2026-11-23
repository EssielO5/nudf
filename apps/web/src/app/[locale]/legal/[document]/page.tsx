import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { getTranslations, setRequestLocale } from "next-intl/server";
import {
  formatLegalDate,
  getLegalDocument,
  legalPagePath,
  legalPageUrl,
  legalSlugs,
  type LegalBlock,
} from "@/lib/legal";
import { publicPageMetadata, SITE_NAME } from "@/lib/seo";

/**
 * Pages légales (#52) : mentions, confidentialité, cookies et conditions
 * d'utilisation. Contenu statique, bilingue, avec champs à compléter.
 */

interface LegalPageProps {
  params: Promise<{ locale: string; document: string }>;
}

export const dynamicParams = false;

/**
 * La CSP web repose sur un nonce par requête (#53) : une page prérendue
 * servirait des scripts inline sans nonce, que le navigateur bloquerait. Le
 * contenu légal reste local et peu coûteux, le rendu à la demande ne change
 * pas la réponse fonctionnelle.
 */
export const dynamic = "force-dynamic";

export function generateStaticParams(): Array<{ document: string }> {
  return legalSlugs.map((document) => ({ document }));
}

export async function generateMetadata({
  params,
}: LegalPageProps): Promise<Metadata> {
  const { locale, document } = await params;

  // Les textes légaux sont français uniquement en v1 : les autres locales
  // renvoient 404 et ne portent aucune métadonnée.
  if (locale !== "fr") {
    return {};
  }

  const legal = getLegalDocument(document);

  if (legal === null) {
    return {};
  }

  return publicPageMetadata({
    title: `${legal.title} - ${SITE_NAME}`,
    description: legal.description,
    canonical: legalPageUrl(legal.slug),
  });
}

interface LegalBlockViewProps {
  block: LegalBlock;
  toComplete: string;
}

function LegalBlockView({
  block,
  toComplete,
}: LegalBlockViewProps): React.JSX.Element {
  if (block.kind === "paragraph") {
    return <p className="text-base leading-relaxed">{block.text}</p>;
  }

  if (block.kind === "list") {
    return (
      <ul className="list-disc space-y-2 pl-5 text-base leading-relaxed">
        {block.items.map((item) => (
          <li key={item}>{item}</li>
        ))}
      </ul>
    );
  }

  return (
    <div
      data-testid="legal-placeholder"
      className="border border-dashed border-destructive/60 bg-card p-4"
    >
      <p className="w-fit bg-destructive px-2 py-1 text-xs font-bold uppercase tracking-wide text-destructive-foreground">
        {toComplete}
      </p>
      <p className="mt-2 text-base font-semibold leading-relaxed">
        {block.label}
      </p>
    </div>
  );
}

export default async function LegalPage({
  params,
}: LegalPageProps): Promise<React.JSX.Element> {
  const { locale, document } = await params;

  // Textes français uniquement en v1 (PRODUCT.md) : aucune copie anglaise
  // de brouillon juridique n'est publiée.
  if (locale !== "fr") {
    notFound();
  }

  setRequestLocale(locale);

  const legal = getLegalDocument(document);
  if (legal === null) {
    notFound();
  }

  const t = await getTranslations("Legal");
  const toComplete = t("to_complete");
  const updatedAt = formatLegalDate(locale);
  const otherDocuments = legalSlugs
    .filter((slug) => slug !== legal.slug)
    .map((slug) => getLegalDocument(slug))
    .filter((item) => item !== null);

  return (
    <main className="container max-w-3xl py-8 sm:py-12">
      <header className="flex flex-col gap-4">
        <nav aria-label={t("breadcrumb")} className="text-sm">
          <Link
            href={`/${locale}`}
            className="inline-flex min-h-11 items-center font-bold text-secondary underline underline-offset-4"
          >
            {t("breadcrumb_home")}
          </Link>
        </nav>

        <p className="flex items-center gap-2 text-xs font-bold uppercase tracking-[0.18em]">
          <span
            aria-hidden="true"
            className="h-2 w-2 bg-accent"
          />
          {t("section_label")}
        </p>

        <h1 className="font-display text-4xl font-bold leading-none sm:text-5xl">
          {legal.title}
        </h1>
        <p className="max-w-2xl text-base leading-relaxed text-muted-foreground">
          {legal.description}
        </p>
        <p
          data-testid="legal-updated"
          className="text-sm text-muted-foreground"
        >
          {t("updated", { date: updatedAt })}
        </p>

        <div
          data-testid="legal-draft-notice"
          role="note"
          className="border-l-4 border-accent bg-card p-4"
        >
          <p className="font-display text-sm font-bold uppercase tracking-wide">
            {t("draft_title")}
          </p>
          <p className="mt-1 text-base leading-relaxed">
            {t("draft_body")}
          </p>
        </div>
      </header>

      <div className="mt-8 flex flex-col gap-4">
        {legal.intro.map((text) => (
          <p key={text} className="text-base leading-relaxed">
            {text}
          </p>
        ))}
      </div>

      <article className="mt-8 flex flex-col gap-8">
        {legal.sections.map((section) => (
          <section
            key={section.id}
            aria-labelledby={`${section.id}-title`}
            className="border-t border-border pt-6"
          >
            <h2
              id={`${section.id}-title`}
              className="font-display text-2xl font-bold leading-tight"
            >
              {section.heading}
            </h2>
            <div className="mt-3 flex flex-col gap-3">
              {section.blocks.map((block, index) => (
                <LegalBlockView
                  key={`${section.id}-${index}`}
                  block={block}
                  toComplete={toComplete}
                />
              ))}
            </div>
          </section>
        ))}
      </article>

      <nav
        aria-label={t("other_pages")}
        className="mt-10 border-t border-border pt-6"
      >
        <h2 className="font-display text-xl font-bold">
          {t("other_pages")}
        </h2>
        <ul className="mt-2 flex flex-col gap-1 sm:flex-row sm:flex-wrap sm:gap-x-6">
          {otherDocuments.map((item) => (
            <li key={item.slug}>
              <Link
                href={legalPagePath(item.slug)}
                className="inline-flex min-h-11 items-center font-bold text-secondary underline underline-offset-4"
              >
                {item.title}
              </Link>
            </li>
          ))}
        </ul>
      </nav>
    </main>
  );
}
