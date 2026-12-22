import { getSettings } from "@/lib/settings";
import { WhatsAppAdLink } from "@/components/layout/whatsapp-ad-link";

// Site visitors' WhatsApp message carries "REF: SITE" so leads from the
// website are told apart from the ads; a visit that came from a Google,
// TikTok or Meta ad click is tagged GG / TT / META instead, and the property
// being looked at goes in as its link + "BIEN: <id>" (see whatsapp-ad-link.tsx
// and app/wa-google/route.ts).

/** Digits only, with a local "0" trunk prefix turned into Morocco's 212. */
export function whatsappDigits(value: string): string {
  const digits = value.replace(/\D/g, "");
  return digits.startsWith("0") ? `212${digits.slice(1)}` : digits;
}

/**
 * Floating WhatsApp button, bottom corner of every public page. The number
 * comes from the admin settings (WhatsApp link, else WhatsApp number), so it
 * changes from the back-office without a deploy. Renders nothing if neither
 * is set.
 */
export async function FloatingWhatsApp() {
  const settings = await getSettings();
  const source = settings.social_whatsapp || settings.contact_whatsapp;
  if (!source) return null;
  const digits = whatsappDigits(source);
  if (digits.length < 9) return null;

  return (
    <WhatsAppAdLink
      digits={digits}
      aria-label="WhatsApp"
      className="fixed bottom-5 end-5 z-50 inline-flex h-14 w-14 items-center justify-center rounded-full bg-[#25D366] text-white shadow-lg ring-1 ring-black/5 transition-transform hover:scale-105 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#25D366]/40"
    >
      <svg viewBox="0 0 24 24" className="h-7 w-7" fill="currentColor" aria-hidden="true">
        <path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.21 3.07.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.22 1.36.19 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35ZM12.05 21.5h-.01a9.45 9.45 0 0 1-4.82-1.32l-.35-.21-3.58.94.96-3.49-.23-.36a9.42 9.42 0 0 1-1.45-5.03c0-5.21 4.24-9.45 9.46-9.45a9.4 9.4 0 0 1 6.69 2.77 9.4 9.4 0 0 1 2.77 6.69c0 5.21-4.24 9.46-9.44 9.46Zm8.04-17.5A11.3 11.3 0 0 0 12.05.67C5.78.67.68 5.77.67 12.04c0 2 .52 3.96 1.52 5.69L.57 23.33l5.73-1.5a11.36 11.36 0 0 0 5.74 1.46h.01c6.27 0 11.37-5.1 11.37-11.37 0-3.04-1.18-5.89-3.33-8.04Z" />
      </svg>
    </WhatsAppAdLink>
  );
}
