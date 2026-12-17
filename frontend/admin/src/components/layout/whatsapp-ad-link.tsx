"use client";

import { useCallback, useEffect, useState, type MouseEvent, type ReactNode } from "react";
import { usePathname } from "next/navigation";

const KEY = "kh_ad_ref";
const LAST_PROPERTY_KEY = "kh_last_property";

type Ref = "SITE" | "GG" | "TT" | "META";

/** What the visitor says they saw, per source. */
const SEEN: Record<Ref, string> = {
  SITE: "شفت الموقع ديالكم",
  GG: "شفت الإعلان ديالكم فجوجل",
  TT: "شفت الإعلان ديالكم فتيك توك",
  META: "شفت الإعلان ديالكم ففيسبوك/إنستغرام",
};

type SeenProperty = { id: number; title?: string };

/** Which ad brought this visit, from the click id / UTM on the landing URL. */
function refFromUrl(params: URLSearchParams): Ref | null {
  const utm = (params.get("utm_source") ?? "").toLowerCase();
  if (params.has("gclid") || params.has("gbraid") || params.has("wbraid") || utm === "google" || utm === "youtube") return "GG";
  if (params.has("ttclid") || utm === "tiktok") return "TT";
  if (params.has("fbclid") || ["facebook", "instagram", "fb", "ig", "meta"].includes(utm)) return "META";
  return null;
}

/** The property whose page this is, from the URL (/properties/12). */
function propertyIdFromPath(pathname: string | null): number | null {
  const match = pathname?.match(/^\/properties\/(\d+)/);
  return match ? Number(match[1]) : null;
}

function readLastProperty(): SeenProperty | null {
  try {
    const raw = sessionStorage.getItem(LAST_PROPERTY_KEY);
    const parsed = raw ? (JSON.parse(raw) as SeenProperty) : null;
    return parsed && Number.isInteger(parsed.id) ? parsed : null;
  } catch {
    return null;
  }
}

function readRef(): Ref {
  try {
    const fromUrl = refFromUrl(new URLSearchParams(window.location.search));
    if (fromUrl) sessionStorage.setItem(KEY, fromUrl);
    const stored = sessionStorage.getItem(KEY) as Ref | null;
    return stored && stored in SEEN ? stored : "SITE";
  } catch {
    return "SITE"; // sessionStorage unavailable (private mode)
  }
}

/**
 * The prefilled message. With a property it carries the property's link (WhatsApp
 * shows its photo) and "BIEN: <id>", which the CRM reads to link the
 * conversation to that property; "REF: XX" gives the lead's source.
 */
export function whatsappText(ref: Ref, property: SeenProperty | null, current: boolean, origin: string): string {
  if (!property) return `السلام، ${SEEN[ref]} وبغيت معلومات على العقار (REF: ${ref})`;

  const url = `${origin}/properties/${property.id}`;
  const intro = current
    ? `السلام، ${SEEN[ref]} وبغيت معلومات على هاد العقار:`
    : `السلام، ${SEEN[ref]} وبغيت معلومات. آخر عقار شفت:`;
  return [intro, property.title ? `🏠 ${property.title}` : null, url, `(REF: ${ref} · BIEN: ${property.id})`]
    .filter(Boolean)
    .join("\n");
}

/**
 * The site's WhatsApp link: the prefilled message says where the visitor came
 * from (so the CRM files the lead under Google / TikTok / Meta rather than
 * "Site web") and which property they are asking about: the one on screen, or
 * else the last one they opened during this visit. The ad seen at landing is
 * kept for the visit (sessionStorage), since the visitor usually browses a few
 * pages before writing.
 *
 * Pass `property` on a property page so its title goes in the message and is
 * remembered for the rest of the visit.
 */
export function WhatsAppAdLink({
  digits,
  property,
  children,
  ...rest
}: {
  digits: string;
  property?: SeenProperty;
  children: ReactNode;
  className?: string;
  "aria-label"?: string;
}) {
  const pathname = usePathname();
  const pageId = property?.id ?? propertyIdFromPath(pathname);

  const build = useCallback(() => {
    const ref = readRef();
    const last = readLastProperty();
    const shown: SeenProperty | null = pageId
      ? { id: pageId, title: property?.title ?? (last?.id === pageId ? last.title : undefined) }
      : last;
    const text = whatsappText(ref, shown, pageId !== null, window.location.origin);
    return `https://wa.me/${digits}?text=${encodeURIComponent(text)}`;
  }, [digits, pageId, property?.title]);

  const [href, setHref] = useState(
    `https://wa.me/${digits}?text=${encodeURIComponent(whatsappText("SITE", null, false, ""))}`,
  );

  useEffect(() => {
    if (property) {
      try {
        sessionStorage.setItem(LAST_PROPERTY_KEY, JSON.stringify(property));
      } catch {
        // private mode: only the current page is known
      }
    }
    // eslint-disable-next-line react-hooks/set-state-in-effect -- browser-only data, read after hydration
    setHref(build());
  }, [build, property]);

  // Rebuilt at click time too: another button on the page may have just
  // remembered the property's title.
  function onClick(event: MouseEvent<HTMLAnchorElement>) {
    event.currentTarget.href = build();
  }

  return (
    <a href={href} onClick={onClick} target="_blank" rel="noopener noreferrer" {...rest}>
      {children}
    </a>
  );
}
