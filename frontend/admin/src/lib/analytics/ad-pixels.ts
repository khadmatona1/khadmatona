/**
 * Meta Pixel + TikTok Pixel events for the public site.
 *
 * The pixel ids come from the admin settings (Paramètres > Suivi des
 * publicités) and are loaded by <AdPixels />. The first-party tracker
 * (tracker.ts) calls reportPixelEvent() for the same lead events it sends
 * to Google Ads, so all three ad platforms learn who became a lead.
 */

type Fbq = (...args: unknown[]) => void;
interface Ttq {
  track: (event: string, params?: Record<string, unknown>) => void;
}

declare global {
  interface Window {
    fbq?: Fbq;
    ttq?: Ttq;
  }
}

/** Tracker event -> [Meta standard event, TikTok standard event]. */
const EVENTS: Partial<Record<string, [string, string]>> = {
  whatsapp_click: ["Contact", "Contact"],
  phone_click: ["Contact", "Contact"],
  email_click: ["Contact", "Contact"],
  form_submitted: ["Lead", "SubmitForm"],
  visit_request_submitted: ["Schedule", "SubmitForm"],
};

/** Fires the Meta / TikTok event mapped to a tracker event, if any. Never throws. */
export function reportPixelEvent(eventType: string, params?: Record<string, unknown>): void {
  const mapped = EVENTS[eventType];
  if (!mapped || typeof window === "undefined") return;
  try {
    if (typeof window.fbq === "function") window.fbq("track", mapped[0], params);
  } catch {
    // Tracking must never break the page.
  }
  try {
    window.ttq?.track(mapped[1], params);
  } catch {
    // Tracking must never break the page.
  }
}

/** Property page view: lets Meta / TikTok retarget people who looked at a listing. */
export function reportPropertyView(property: { id: number; title: string; price?: number | null }): void {
  if (typeof window === "undefined") return;
  const params = {
    content_ids: [String(property.id)],
    content_type: "product",
    content_name: property.title,
    ...(property.price ? { value: property.price, currency: "MAD" } : {}),
  };
  try {
    if (typeof window.fbq === "function") window.fbq("track", "ViewContent", params);
  } catch {
    // ignore
  }
  try {
    window.ttq?.track("ViewContent", { ...params, content_id: String(property.id) });
  } catch {
    // ignore
  }
}

export const META_PIXEL_ID = /^\d{6,20}$/;
export const TIKTOK_PIXEL_ID = /^[A-Z0-9]{8,32}$/;
