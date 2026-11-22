# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

**Primary:** a Cotonou resident deciding where to eat, usually on a phone, often while already out. They have a cuisine, a budget, and a distance in mind. They want a quick, trustworthy answer - not a directory to browse for ten minutes.

**Secondary:** the restaurateur who needs a credible local presence and a reason to keep the menu current. In v1 this is handled through a signed magic link, not an account.

## Product Purpose

Nùdutin helps people in Cotonou find a nearby restaurant and trust what they will eat there. Success is a visitor who picks a restaurant with enough confidence to go, and a restaurateur who keeps the menu fresh because the platform gives them visible value.

## Positioning

The product is not "another restaurant directory". Its mechanism is **freshness made visible**: menus are verified by the restaurateur, the last verification is shown publicly, and the visitor can filter for recently verified menus. Local Cotonou context and French-language content come first. No commission on orders (ADR-011).

## Operating Context

- Mobile-first usage, frequently on variable or low bandwidth.
- Visitors may share a restaurant page on WhatsApp.
- Restaurateurs are not assumed to be technical; the magic link must work without an account or an app install.
- Menu prices are in FCFA and shown in French formatting.
- The user's precise geolocation is used for the current search and is **never persisted** (ADR-002).

## Capabilities and Constraints

**Available in v1:** geolocated restaurant list with distance, cuisine and price filters, sort, pagination; three card layouts (standard, featured, compact) assigned deterministically to demo restaurants; restaurant detail with hours, contact links, and a menu in three layouts (sections, two columns, accordion); public freshness badge and "menus à jour" filter; click tracking; restaurateur magic link to verify a menu and toggle dish availability; scheduled reminders. Variants are editorial demo assignments, not a restaurateur setting.

**Not in v1:** client accounts, cart, ordering, payment, reviews, favourites, real-time messaging, delivery, admin back-office, English UI, native apps (ADR-012). Do not design screens that imply these exist.

**Technical constraints:** Next.js 15.5 App Router (React 19, ADR-015), TypeScript strict, Tailwind, next-intl (fr), Laravel 12 API. The web app lives in `apps/web`; the API lives in `apps/api`. Design work must stay inside `apps/web` and must not change the API contract.

## Brand Commitments

- Name: **Nùdutin**. French-language interface, Cotonou anchor.
- Visual world: **MAQUIS** (validated 2026-10-31) - sand ground, palm green, hibiscus, mango; Bricolage Grotesque for display, Source Sans 3 for text. Warm, direct, local; never corporate or generic "food-tech".
- Tone: warm, direct, local, never corporate or generic "food-tech".

## Evidence on Hand

- 50 seeded demo restaurants across Cotonou, Abomey-Calavi, Ouidah and Porto-Novo, with credible names, cuisines, prices, hours, menus and short descriptions in FCFA.
- Ratings are seeded demo data, not real reviews. Do not present them as verified testimonials.
- **No real photographs.** The current UI uses 12 Unsplash demo photos, credited in `public/images/CREDITS.md`; they must be replaced by real restaurant photos. Never use Deliveroo/Uber Eats assets.
- No real restaurateur testimonials, press or case studies. Do not invent them.

## Product Principles

1. **Freshness over breadth.** A verified menu is worth more than ten unverified listings.
2. **Answer first, browse second.** The nearest good option should be reachable in one or two actions.
3. **Mobile and low-bandwidth are the default**, not a breakpoint afterthought.
4. **Trust is shown, not claimed.** Badges, dates and states must be specific and honest.
5. **Local voice, no PII.** Cotonou context, French copy, geolocation never stored.

## Accessibility & Inclusion

Target **WCAG 2.2 AA** for the web interface: visible focus, keyboard reachability, contrast, 44 px touch targets, labelled controls, meaningful alt text, no motion-only feedback, and `prefers-reduced-motion` respected. The interface is French-only in v1; copy must stay plain and readable for non-experts.
