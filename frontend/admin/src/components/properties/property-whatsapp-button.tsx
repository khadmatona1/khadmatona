import { getTranslations } from "next-intl/server";
import { getSettings } from "@/lib/settings";
import { WhatsAppAdLink } from "@/components/layout/whatsapp-ad-link";
import { whatsappDigits } from "@/components/layout/floating-whatsapp";

/**
 * "Ask on WhatsApp" on a property page: the prefilled message carries this
 * property's title and link, so the team knows at once which property the
 * client means, and the CRM links the conversation to it.
 */
export async function PropertyWhatsAppButton({ id, title }: { id: number; title: string }) {
  const settings = await getSettings();
  const source = settings.social_whatsapp || settings.contact_whatsapp;
  if (!source) return null;
  const digits = whatsappDigits(source);
  if (digits.length < 9) return null;
  const t = await getTranslations("PropertyDetail");

  return (
    <div>
      <WhatsAppAdLink
        digits={digits}
        property={{ id, title }}
        className="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#25D366] px-4 py-3 text-sm font-bold text-white shadow-sm transition hover:brightness-105 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-[#25D366]/40"
      >
        <svg viewBox="0 0 24 24" className="h-5 w-5" fill="currentColor" aria-hidden="true">
          <path d="M12.05 21.5h-.01a9.45 9.45 0 0 1-4.82-1.32l-.35-.21-3.58.94.96-3.49-.23-.36a9.42 9.42 0 0 1-1.45-5.03c0-5.21 4.24-9.45 9.46-9.45a9.4 9.4 0 0 1 6.69 2.77 9.4 9.4 0 0 1 2.77 6.69c0 5.21-4.24 9.46-9.44 9.46Zm8.04-17.5A11.3 11.3 0 0 0 12.05.67C5.78.67.68 5.77.67 12.04c0 2 .52 3.96 1.52 5.69L.57 23.33l5.73-1.5a11.36 11.36 0 0 0 5.74 1.46h.01c6.27 0 11.37-5.1 11.37-11.37 0-3.04-1.18-5.89-3.33-8.04Z" />
        </svg>
        {t("askWhatsApp")}
      </WhatsAppAdLink>
      <p className="mt-1.5 text-center text-xs text-text-muted">{t("askWhatsAppHint")}</p>
    </div>
  );
}
