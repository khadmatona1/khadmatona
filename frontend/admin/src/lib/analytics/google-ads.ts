/**
 * Google Ads conversion tracking for the public site.
 *
 * The Google tag (gtag.js) is loaded by <GoogleAdsTag /> in the public
 * layout, and the first-party tracker (tracker.ts) calls
 * reportGoogleAdsConversion() for the events that are leads for the
 * Performance Max campaign: a WhatsApp click, a phone click and a submitted
 * form. Staff accounts are never reported (the tracker drops their events
 * before they get here).
 *
 * The tag id and conversion labels are public (they end up in every page's
 * HTML anyway), so they live here with an optional NEXT_PUBLIC_ override,
 * which spares a Docker build argument per value. Leaving the id empty
 * turns the whole thing off.
 */

const GOOGLE_ADS_ID = process.env.NEXT_PUBLIC_GOOGLE_ADS_ID ?? "";

/** Conversion label per tracker event (the part after the slash in send_to). */
const CONVERSION_LABELS: Partial<Record<string, string>> = {
  whatsapp_click: process.env.NEXT_PUBLIC_GOOGLE_ADS_LABEL_WHATSAPP ?? "",
  phone_click: process.env.NEXT_PUBLIC_GOOGLE_ADS_LABEL_PHONE ?? "",
  form_submitted: process.env.NEXT_PUBLIC_GOOGLE_ADS_LABEL_FORM ?? "",
};

type Gtag = (...args: unknown[]) => void;

declare global {
  interface Window {
    dataLayer?: unknown[];
    gtag?: Gtag;
  }
}

export function googleAdsId(): string | null {
  return /^AW-\d+$/.test(GOOGLE_ADS_ID) ? GOOGLE_ADS_ID : null;
}

/** Fires the Google Ads conversion mapped to a tracker event, if any. Never throws. */
export function reportGoogleAdsConversion(eventType: string): void {
  try {
    const id = googleAdsId();
    const label = CONVERSION_LABELS[eventType];
    if (!id || !label || typeof window === "undefined" || typeof window.gtag !== "function") return;
    window.gtag("event", "conversion", { send_to: `${id}/${label}` });
  } catch {
    // Tracking must never break the page.
  }
}
