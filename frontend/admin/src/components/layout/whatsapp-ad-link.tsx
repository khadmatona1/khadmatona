"use client";

import { useEffect, useState, type ReactNode } from "react";

const KEY = "kh_ad_ref";

type Ref = "SITE" | "GG" | "TT" | "META";

const TEXT: Record<Ref, string> = {
  SITE: "السلام، شفت الموقع ديالكم وبغيت معلومات على العقار (REF: SITE)",
  GG: "السلام، شفت الإعلان ديالكم فجوجل وبغيت معلومات على العقار (REF: GG)",
  TT: "السلام، شفت الإعلان ديالكم فتيك توك وبغيت معلومات على العقار (REF: TT)",
  META: "السلام، شفت الإعلان ديالكم ففيسبوك/إنستغرام وبغيت معلومات على العقار (REF: META)",
};

/** Which ad brought this visit, from the click id / UTM on the landing URL. */
function refFromUrl(params: URLSearchParams): Ref | null {
  const utm = (params.get("utm_source") ?? "").toLowerCase();
  if (params.has("gclid") || params.has("gbraid") || params.has("wbraid") || utm === "google" || utm === "youtube") return "GG";
  if (params.has("ttclid") || utm === "tiktok") return "TT";
  if (params.has("fbclid") || ["facebook", "instagram", "fb", "ig", "meta"].includes(utm)) return "META";
  return null;
}

/**
 * The site's WhatsApp link: the prefilled message says where the visitor came
 * from, so the CRM files the lead under Google / TikTok / Meta rather than
 * "Site web". The ad seen at landing is kept for the visit (sessionStorage),
 * since the visitor usually browses a few pages before writing.
 */
export function WhatsAppAdLink({ digits, children, ...rest }: { digits: string; children: ReactNode; className?: string; "aria-label"?: string }) {
  const [ref, setRef] = useState<Ref>("SITE");

  useEffect(() => {
    try {
      const fromUrl = refFromUrl(new URLSearchParams(window.location.search));
      if (fromUrl) sessionStorage.setItem(KEY, fromUrl);
      const stored = sessionStorage.getItem(KEY) as Ref | null;
      // eslint-disable-next-line react-hooks/set-state-in-effect -- browser-only data, read once after hydration
      if (stored && stored in TEXT) setRef(stored);
    } catch {
      // sessionStorage unavailable (private mode): keep REF: SITE.
    }
  }, []);

  return (
    <a href={`https://wa.me/${digits}?text=${encodeURIComponent(TEXT[ref])}`} target="_blank" rel="noopener noreferrer" {...rest}>
      {children}
    </a>
  );
}
