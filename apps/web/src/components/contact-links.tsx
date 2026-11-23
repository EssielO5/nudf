"use client";

import { MapPin, Phone } from "lucide-react";
import { useTranslations } from "next-intl";
import { formatAddress } from "@/lib/format";

const API_URL =
  process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000";

interface ContactLinksProps {
  slug: string;
  phone: string | null;
  address: string | null;
  city: string | null;
}

/** Coordonnées + tracking clic fire-and-forget (ADR-013, jamais bloquant, sans cookie). */
export function ContactLinks({
  slug,
  phone,
  address,
  city,
}: ContactLinksProps): React.JSX.Element | null {
  const t = useTranslations("Restaurants");
  const place = formatAddress(address, city);

  if (phone === null && place === "") {
    return null;
  }

  const track = (target: "phone" | "address"): void => {
    void fetch(`${API_URL}/api/v1/restaurants/${slug}/click`, {
      method: "POST",
      credentials: "omit",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      body: JSON.stringify({ target }),
    }).catch(() => {
      // Fire-and-forget : un échec de tracking ne bloque jamais l'utilisateur.
    });
  };

  return (
    <dl className="flex flex-col gap-1 text-sm">
      {place !== "" ? (
        <div className="flex gap-2">
          <dt className="inline-flex items-center gap-1 text-muted-foreground">
            <MapPin size={14} aria-hidden />
            {t("address")}
          </dt>
          <dd>{place}</dd>
        </div>
      ) : null}
      {phone !== null ? (
        <div className="flex gap-2">
          <dt className="inline-flex items-center gap-1 text-muted-foreground">
            <Phone size={14} aria-hidden />
            {t("phone")}
          </dt>
          <dd>
            <a href={`tel:${phone}`} onClick={() => track("phone")}>
              {phone}
            </a>
          </dd>
        </div>
      ) : null}
    </dl>
  );
}
