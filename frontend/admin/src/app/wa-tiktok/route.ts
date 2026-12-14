// Ad-tracking WhatsApp link for TikTok ads (same idea as /wa-google): the
// ad's link points here and we bounce to wa.me with a prefilled message
// tagged "REF: TT", so the CRM files the lead under TikTok.
const WHATSAPP_NUMBER = "212660628693";
const MESSAGE =
  "السلام، شفت الإعلان ديالكم فتيك توك وبغيت معلومات على العقار (REF: TT)";

export function GET() {
  const location = `https://wa.me/${WHATSAPP_NUMBER}?text=${encodeURIComponent(MESSAGE)}`;
  return new Response(null, {
    status: 307,
    headers: { Location: location, "Cache-Control": "no-store" },
  });
}
