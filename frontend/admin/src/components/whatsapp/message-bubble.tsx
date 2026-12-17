"use client";

import { useTranslations } from "next-intl";
import clsx from "clsx";
import { AlertCircle, Check, CheckCheck, Clock, ExternalLink, FileText, Megaphone, MapPin } from "lucide-react";
import { whatsappMediaUrl } from "@/lib/whatsapp";
import type { WhatsAppMessage } from "@/types/whatsapp";

/**
 * Mostly-Arabic text reads right to left even when it starts with a Latin
 * word (e.g. "{prenom}، …" with the client's Latin name), which dir="auto"
 * would render left to right.
 */
function textDir(text: string): "rtl" | "auto" {
  const arabic = text.match(/[\u0600-\u06FF\u0750-\u077F\uFB50-\uFDFF\uFE70-\uFEFF]/g)?.length ?? 0;
  const latin = text.match(/[A-Za-z\u00C0-\u024F]/g)?.length ?? 0;
  return arabic > latin ? "rtl" : "auto";
}

/** Message text with its links clickable (e.g. the property link from the site). */
function Linkified({ text }: { text: string }) {
  const parts = text.split(/(https?:\/\/[^\s]+)/g);
  return (
    <>
      {parts.map((part, i) =>
        /^https?:\/\//.test(part) ? (
          <a key={i} href={part} target="_blank" rel="noopener noreferrer" dir="ltr" className="break-all font-semibold text-[#027EB5] underline">
            {part}
          </a>
        ) : (
          part
        ),
      )}
    </>
  );
}

const timeFormatter = new Intl.DateTimeFormat("fr-FR", { hour: "2-digit", minute: "2-digit" });

function StatusIcon({ status }: { status: WhatsAppMessage["status"] }) {
  const t = useTranslations("WhatsAppThread");
  const label = t(`status.${status}`);

  switch (status) {
    case "queued":
      return <Clock className="h-3.5 w-3.5" aria-label={label} />;
    case "sent":
      return <Check className="h-3.5 w-3.5" aria-label={label} />;
    case "delivered":
      return <CheckCheck className="h-3.5 w-3.5" aria-label={label} />;
    case "read":
      return <CheckCheck className="h-3.5 w-3.5 text-info" aria-label={label} />;
    case "failed":
      return <AlertCircle className="h-3.5 w-3.5 text-error" aria-label={label} />;
    default:
      return null;
  }
}

/** One chat bubble: who sent it, content (text/media/location/template), time, delivery status. */
export function MessageBubble({ message }: { message: WhatsAppMessage }) {
  const t = useTranslations("WhatsAppThread");
  const outbound = message.direction === "outbound";
  const isTemplate = message.type === "template";

  const senderLabel =
    message.sender_type === "ai"
      ? t("senderAi")
      : outbound
        ? message.from_phone_app
          ? "📱 Depuis le téléphone"
          : (message.sender_name ?? t("senderAgent"))
        : null;

  return (
    <div className={clsx("flex", outbound ? "justify-end" : "justify-start")}>
      <div
        className={clsx(
          "max-w-[85%] rounded-xl px-3 py-2 text-sm shadow-sm sm:max-w-[70%]",
          outbound ? "rounded-tr-sm bg-[#D9FDD3] text-[#111B21]" : "rounded-tl-sm bg-surface text-text",
          message.status === "failed" && "border border-error/40",
        )}
      >
        {senderLabel && (
          <p className="mb-0.5 text-[0.7rem] font-bold tracking-wide text-gold-primary uppercase">{senderLabel}</p>
        )}

        {message.ad && (
          <div className="mb-1.5 rounded-lg border-s-4 border-[#1877F2] bg-[#1877F2]/10 px-2.5 py-1.5">
            <p className="flex items-center gap-1 text-[0.7rem] font-bold text-[#1877F2] uppercase">
              <Megaphone className="h-3.5 w-3.5" aria-hidden="true" /> {message.ad.source_type === "post" ? "Publication" : "Annonce"} Facebook / Instagram
            </p>
            {message.ad.headline && <p className="mt-0.5 font-semibold">{message.ad.headline}</p>}
            {message.ad.body && <p className="line-clamp-3 text-xs text-text-muted">{message.ad.body}</p>}
            {message.ad.source_url && (
              <a href={message.ad.source_url} target="_blank" rel="noopener noreferrer" className="mt-1 inline-flex items-center gap-1 text-xs font-semibold text-[#1877F2] underline">
                <ExternalLink className="h-3 w-3" aria-hidden="true" /> Voir l&apos;annonce
              </a>
            )}
          </div>
        )}
        {message.outbound_media?.kind === "image" && message.outbound_media.preview_url && (
          // eslint-disable-next-line @next/next/no-img-element -- Cloudinary preview
          <img src={message.outbound_media.preview_url} alt="" loading="lazy" className="mb-1 max-h-72 rounded-md" />
        )}
        {message.outbound_media?.kind === "video" && message.outbound_media.url && (
          <video controls preload="none" poster={message.outbound_media.preview_url ?? undefined} src={message.outbound_media.url} className="mb-1 max-h-72 rounded-md" />
        )}
        {message.outbound_media?.kind === "audio" && message.outbound_media.url && (
          <audio controls preload="none" src={message.outbound_media.url} className="mb-1 max-w-full" />
        )}
        {message.has_media && message.type === "image" && (
          // eslint-disable-next-line @next/next/no-img-element -- authenticated proxy URL, not optimizable by next/image
          <img
            src={whatsappMediaUrl(message.id)}
            alt={message.body ?? t("image")}
            loading="lazy"
            className="mb-1 max-h-72 rounded-md"
          />
        )}
        {message.has_media && message.type === "audio" && (
          <audio controls preload="none" src={whatsappMediaUrl(message.id)} className="mb-1 max-w-full" />
        )}
        {message.has_media && message.type === "video" && (
          <video controls preload="none" src={whatsappMediaUrl(message.id)} className="mb-1 max-h-72 rounded-md" />
        )}
        {message.has_media && !["image", "audio", "video"].includes(message.type) && (
          <a
            href={whatsappMediaUrl(message.id)}
            target="_blank"
            rel="noopener noreferrer"
            className="mb-1 flex items-center gap-1.5 font-semibold text-gold-primary hover:underline"
          >
            <FileText className="h-4 w-4" aria-hidden="true" />
            {message.media_filename ?? t("openAttachment")}
          </a>
        )}
        {message.type === "location" && (
          <p className="mb-1 flex items-center gap-1.5 text-text-muted">
            <MapPin className="h-4 w-4" aria-hidden="true" />
            {t("location")}
          </p>
        )}
        {!message.has_media && !message.outbound_media && !["text", "location", "template"].includes(message.type) && !message.body && (
          <p className="italic text-text-muted">[{message.type}]</p>
        )}

        {message.body && (
          <p dir={textDir(message.body)} className={clsx("break-words whitespace-pre-wrap", isTemplate && "italic text-text-muted")}>
            <Linkified text={message.body} />
          </p>
        )}

        {message.status === "failed" && (
          <p className="mt-1 text-xs font-semibold text-error">
            {t("sendFailed")}
            {message.error_message ? ` - ${message.error_message}` : ""}
          </p>
        )}

        <p className="mt-1 flex items-center justify-end gap-1 text-[0.7rem] text-text-muted">
          <span>{timeFormatter.format(new Date(message.occurred_at))}</span>
          {outbound && <StatusIcon status={message.status} />}
        </p>
      </div>
    </div>
  );
}
