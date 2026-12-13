// Ad-tracking WhatsApp link for the Google Ads campaign. Google Ads only
// accepts links on the ad's own domain, so the campaign's "WhatsApp" link
// points here and we bounce to wa.me with a prefilled message tagged
// "REF: GG" - leads from Google/YouTube are then recognisable in WhatsApp,
// separate from the Meta and TikTok ads.
//
// A route handler rather than a next.config redirect: the config redirect
// decoded the Arabic text back into the Location header, which Node rejects
// (non-ASCII header value) and the request ended in a 500.
const WHATSAPP_NUMBER = "212660628693";
const MESSAGE =
  "السلام، شفت الإعلان ديالكم فجوجل وبغيت معلومات على العقار 🏠 (REF: GG)";

export function GET() {
  // encodeURIComponent (spaces as %20, not "+") so every WhatsApp client
  // shows the message as written.
  const location = `https://wa.me/${WHATSAPP_NUMBER}?text=${encodeURIComponent(MESSAGE)}`;
  return new Response(null, {
    status: 307,
    headers: { Location: location, "Cache-Control": "no-store" },
  });
}
