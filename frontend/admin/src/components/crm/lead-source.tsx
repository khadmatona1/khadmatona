import clsx from "clsx";
import type { LeadSource } from "@/types/whatsapp";

/** Where a WhatsApp lead came from: label, brand colors and a small logo. */
export const LEAD_SOURCES: { value: LeadSource; label: string; soft: string; color: string; hint: string }[] = [
  { value: "meta", label: "Meta", hint: "Pub Facebook / Instagram (ou message pré-rempli de Meta)", soft: "#E7F0FF", color: "#0866FF" },
  { value: "google", label: "Google", hint: "Pub Google (lien /wa-google, ou visite du site venue d’une pub Google)", soft: "#EEF4FF", color: "#1A73E8" },
  { value: "tiktok", label: "TikTok", hint: "Pub ou profil TikTok (lien /wa-tiktok)", soft: "#F1F1F1", color: "#111111" },
  { value: "site", label: "Site web", hint: "Bouton WhatsApp du site, sans pub", soft: "#FBF3DC", color: "#9A7416" },
  { value: "team", label: "Équipe", hint: "C’est nous qui avons écrit en premier", soft: "#F1F0FB", color: "#6D5BD0" },
  { value: "direct", label: "Direct", hint: "A écrit au numéro sans lien suivi : numéro enregistré, bio, bouche-à-oreille, ou pub sans lien suivi", soft: "#E8F8EE", color: "#16A34A" },
];

export function leadSource(value: string | null | undefined) {
  return LEAD_SOURCES.find((s) => s.value === value) ?? LEAD_SOURCES[LEAD_SOURCES.length - 1];
}

/** Brand mark drawn inline (no external images, so no CSP/hotlink issue). */
export function LeadSourceLogo({ source, size = 16, className }: { source: string | null | undefined; size?: number; className?: string }) {
  const s = leadSource(source).value;
  const common = { width: size, height: size, viewBox: "0 0 24 24", className: clsx("shrink-0", className), "aria-hidden": true } as const;

  switch (s) {
    case "meta":
      // Meta "infinity" mark.
      return (
        <svg {...common}>
          <path
            fill="#0866FF"
            d="M6.9 6C4.2 6 2 9.3 2 13c0 2.6 1.3 4.5 3.4 4.5 1.9 0 3.2-1.4 5.2-4.8l1.1-1.9.4.6c1.9 3.4 3.5 6.1 6.1 6.1 2.4 0 3.8-2.1 3.8-5.1C22 8.6 19.7 6 17 6c-1.8 0-3.3 1.2-5 3.6C10.4 7.2 8.8 6 6.9 6Zm.1 2.3c1.2 0 2.2.9 3.8 3.3l-1.2 2c-1.6 2.6-2.4 3.6-3.6 3.6-1 0-1.6-.9-1.6-2.4 0-3.3 1.4-6.5 2.6-6.5Zm10 0c1.6 0 2.8 2.4 2.8 5.3 0 1.7-.6 2.8-1.6 2.8-1.2 0-2.1-1.3-4-4.6l-.6-1.1c1.3-1.8 2.3-2.4 3.4-2.4Z"
          />
        </svg>
      );
    case "google":
      // Google "G" in its four colors.
      return (
        <svg {...common}>
          <path fill="#4285F4" d="M21.6 12.2c0-.7-.1-1.4-.2-2H12v3.8h5.4a4.6 4.6 0 0 1-2 3v2.5h3.2c1.9-1.7 3-4.3 3-7.3Z" />
          <path fill="#34A853" d="M12 22c2.7 0 5-.9 6.6-2.4l-3.2-2.5c-.9.6-2 1-3.4 1-2.6 0-4.8-1.8-5.6-4.1H3.1v2.6A10 10 0 0 0 12 22Z" />
          <path fill="#FBBC05" d="M6.4 14c-.2-.6-.3-1.3-.3-2s.1-1.4.3-2V7.4H3.1a10 10 0 0 0 0 9.2L6.4 14Z" />
          <path fill="#EA4335" d="M12 5.9c1.5 0 2.8.5 3.8 1.5l2.9-2.9A10 10 0 0 0 3.1 7.4L6.4 10c.8-2.3 3-4.1 5.6-4.1Z" />
        </svg>
      );
    case "tiktok":
      // TikTok note with its cyan / red offset.
      return (
        <svg {...common}>
          <path fill="#25F4EE" d="M15.3 3h-3v12.2a2.6 2.6 0 1 1-2.6-2.6c.3 0 .5 0 .8.1V9.6a5.7 5.7 0 1 0 4.8 5.6V9a7.4 7.4 0 0 0 4.2 1.3v-3c-2.3 0-4.2-1.9-4.2-4.3Z" transform="translate(-0.8 -0.6)" />
          <path fill="#FE2C55" d="M15.3 3h-3v12.2a2.6 2.6 0 1 1-2.6-2.6c.3 0 .5 0 .8.1V9.6a5.7 5.7 0 1 0 4.8 5.6V9a7.4 7.4 0 0 0 4.2 1.3v-3c-2.3 0-4.2-1.9-4.2-4.3Z" transform="translate(0.8 0.6)" />
          <path fill="#111111" d="M15.3 3h-3v12.2a2.6 2.6 0 1 1-2.6-2.6c.3 0 .5 0 .8.1V9.6a5.7 5.7 0 1 0 4.8 5.6V9a7.4 7.4 0 0 0 4.2 1.3v-3c-2.3 0-4.2-1.9-4.2-4.3Z" />
        </svg>
      );
    case "site":
      // Globe (khadmatona.com).
      return (
        <svg {...common} fill="none" stroke="#B8901F" strokeWidth={2} strokeLinecap="round">
          <circle cx="12" cy="12" r="9" />
          <path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3Z" />
        </svg>
      );
    case "team":
      // Our team wrote first (a contact we reached out to).
      return (
        <svg {...common} fill="none" stroke="#6D5BD0" strokeWidth={2} strokeLinecap="round" strokeLinejoin="round">
          <path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20" />
          <circle cx="10" cy="8" r="3.5" />
          <path d="M20 20v-1.5a3.5 3.5 0 0 0-2.6-3.4M15.5 4.6a3.5 3.5 0 0 1 0 6.8" />
        </svg>
      );
    default:
      // WhatsApp bubble: wrote to the number directly.
      return (
        <svg {...common}>
          <path
            fill="#25D366"
            d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.3-.5 0-1 .2-3.2-.7-2.7-1.1-4.4-3.8-4.5-4-.1-.2-1.1-1.4-1.1-2.7s.7-1.9.9-2.2c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.3.5-.4.4c-.1.2-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.6-.1l1.9.9c.3.1.5.2.5.3.1.2.1.7-.1 1.4Z"
          />
        </svg>
      );
  }
}

/** Small pill: logo + name of the source. */
export function LeadSourceBadge({ source, compact = false }: { source: string | null | undefined; compact?: boolean }) {
  const s = leadSource(source);
  return (
    <span
      className={clsx("inline-flex items-center gap-1 rounded-full font-bold", compact ? "px-1.5 py-0.5 text-[0.62rem]" : "px-2.5 py-1 text-xs")}
      style={{ background: s.soft, color: s.color }}
      title={`Source : ${s.label}`}
    >
      <LeadSourceLogo source={s.value} size={compact ? 12 : 14} />
      {s.label}
    </span>
  );
}
