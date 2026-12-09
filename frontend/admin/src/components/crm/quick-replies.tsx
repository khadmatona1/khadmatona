"use client";

import { useEffect, useRef, useState } from "react";
import { ImagePlus, Pencil, Plus, Trash2, Video, X } from "lucide-react";
import { Button } from "@/components/ui/button";
import { ApiError } from "@/lib/api";
import { QUICK_REPLY_COLORS } from "@/lib/crm";
import { modal } from "@/lib/modal";
import {
  createQuickReply,
  deleteQuickReply,
  listQuickReplies,
  sendQuickReply,
  updateQuickReply,
  uploadWhatsAppMedia,
  type QuickReplyValues,
} from "@/lib/whatsapp";
import type { QuickReply, WhatsAppMessage } from "@/types/whatsapp";

const MAX_MEDIA = 4;

/** Create / edit one étiquette: button name, colour, the message, up to 4 photos or videos. */
function QuickReplyEditor({ reply, onSaved }: { reply?: QuickReply; onSaved: () => void }) {
  const [values, setValues] = useState<QuickReplyValues>({
    label: reply?.label ?? "",
    color: reply?.color ?? "green",
    body: reply?.body ?? "",
    media: reply?.media ?? [],
    shared: reply?.shared ?? true,
  });
  const [uploading, setUploading] = useState<number | null>(null);
  const [saving, setSaving] = useState(false);
  const fileRef = useRef<HTMLInputElement>(null);

  async function addFiles(files: FileList | null) {
    if (!files) return;
    for (const file of Array.from(files).slice(0, MAX_MEDIA - values.media.length)) {
      setUploading(0);
      try {
        const item = await uploadWhatsAppMedia(file, (r) => setUploading(Math.round(r * 100)));
        setValues((v) => ({ ...v, media: [...v.media, item].slice(0, MAX_MEDIA) }));
      } catch (caught) {
        modal.error(caught instanceof Error ? caught.message : "Téléversement impossible.");
      } finally {
        setUploading(null);
      }
    }
  }

  async function save() {
    setSaving(true);
    try {
      if (reply) await updateQuickReply(reply.id, values);
      else await createQuickReply(values);
      onSaved();
      modal.close();
    } catch (caught) {
      modal.error(caught instanceof ApiError ? caught.message : "Enregistrement impossible.");
    } finally {
      setSaving(false);
    }
  }

  return (
    <div className="flex w-full max-w-lg flex-col gap-4">
      <h2 className="font-display text-xl font-semibold text-text">{reply ? "Modifier l’étiquette" : "Nouvelle étiquette"}</h2>

      <label className="flex flex-col gap-1.5 text-sm font-semibold text-text">
        Nom du bouton
        <input
          value={values.label}
          maxLength={60}
          onChange={(e) => setValues({ ...values, label: e.target.value })}
          placeholder="Ex. Message d’accueil"
          className="rounded-md border border-border-strong bg-surface px-3 py-2.5 text-sm font-normal"
        />
      </label>

      <div className="flex flex-col gap-1.5 text-sm font-semibold text-text">
        Couleur
        <div className="flex flex-wrap gap-2">
          {Object.entries(QUICK_REPLY_COLORS).map(([key, hex]) => (
            <button
              key={key}
              type="button"
              aria-label={key}
              aria-pressed={values.color === key}
              onClick={() => setValues({ ...values, color: key })}
              className="h-8 w-8 rounded-full"
              style={{ background: hex, outline: values.color === key ? "3px solid #18181B" : "none", outlineOffset: 2 }}
            />
          ))}
        </div>
      </div>

      <label className="flex flex-col gap-1.5 text-sm font-semibold text-text">
        Message envoyé au client
        <textarea
          dir="auto"
          rows={5}
          maxLength={1024}
          value={values.body}
          onChange={(e) => setValues({ ...values, body: e.target.value })}
          placeholder="السلام عليكم {prenom}، مرحبا بيك فـ Khadmatona…"
          className="rounded-md border border-border-strong bg-surface px-3 py-2.5 text-sm font-normal"
        />
        <span className="text-xs font-normal text-text-muted">{"{prenom}"} est remplacé par le prénom du client.</span>
      </label>

      <div className="flex flex-col gap-1.5 text-sm font-semibold text-text">
        Photos ou vidéo (facultatif, jusqu’à 4)
        <div className="grid grid-cols-4 gap-2">
          {values.media.map((m, i) => (
            <div key={m.ref} className="relative aspect-square overflow-hidden rounded-md bg-surface-muted">
              {/* eslint-disable-next-line @next/next/no-img-element -- Cloudinary preview */}
              <img src={m.preview_url} alt="" className="h-full w-full object-cover" />
              {m.kind === "video" && <Video className="absolute bottom-1 left-1 h-4 w-4 text-white drop-shadow" aria-label="Vidéo" />}
              <button
                type="button"
                aria-label="Retirer"
                onClick={() => setValues({ ...values, media: values.media.filter((_, j) => j !== i) })}
                className="absolute end-1 top-1 rounded-full bg-black/60 p-0.5 text-white"
              >
                <X className="h-3.5 w-3.5" />
              </button>
            </div>
          ))}
          {values.media.length < MAX_MEDIA && (
            <button
              type="button"
              onClick={() => fileRef.current?.click()}
              disabled={uploading !== null}
              className="flex aspect-square flex-col items-center justify-center gap-1 rounded-md border border-dashed border-border-strong text-xs font-normal text-text-muted"
            >
              <ImagePlus className="h-5 w-5" aria-hidden="true" />
              {uploading !== null ? `${uploading} %` : "Ajouter"}
            </button>
          )}
        </div>
        <input
          ref={fileRef}
          type="file"
          accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime"
          multiple
          hidden
          onChange={(e) => {
            addFiles(e.target.files);
            e.target.value = "";
          }}
        />
      </div>

      <div className="flex flex-col gap-1.5 text-sm font-semibold text-text">
        Visible par
        <div className="flex gap-4 font-normal">
          <label className="flex items-center gap-1.5">
            <input type="radio" checked={values.shared} onChange={() => setValues({ ...values, shared: true })} /> Toute l’équipe
          </label>
          <label className="flex items-center gap-1.5">
            <input type="radio" checked={!values.shared} onChange={() => setValues({ ...values, shared: false })} /> Moi seulement
          </label>
        </div>
      </div>

      <div className="flex justify-end gap-2">
        <Button variant="secondary" onClick={() => modal.close()}>
          Annuler
        </Button>
        <Button
          onClick={save}
          isLoading={saving}
          disabled={!values.label.trim() || (!values.body.trim() && values.media.length === 0) || uploading !== null}
        >
          Enregistrer
        </Button>
      </div>
    </div>
  );
}

export function openQuickReplyEditor(onSaved: () => void, reply?: QuickReply) {
  modal.custom({ content: <QuickReplyEditor reply={reply} onSaved={onSaved} /> });
}

/**
 * The étiquettes under the conversation: one click sends the prepared
 * message (with its photos/video). Long-press is not needed: the pencil in
 * "Gérer" edits them.
 */
export function QuickReplyBar({
  conversationId,
  disabled,
  onSent,
}: {
  conversationId: number;
  disabled: boolean;
  onSent: (messages: WhatsAppMessage[]) => void;
}) {
  const [replies, setReplies] = useState<QuickReply[]>([]);
  const [sending, setSending] = useState<number | null>(null);
  const [managing, setManaging] = useState(false);

  const reload = () => {
    listQuickReplies().then(setReplies).catch(() => {});
  };

  useEffect(reload, []);

  async function send(reply: QuickReply) {
    setSending(reply.id);
    try {
      onSent(await sendQuickReply(conversationId, reply.id));
    } catch (caught) {
      modal.error(caught instanceof ApiError ? caught.message : "L’étiquette n’a pas pu être envoyée.");
    } finally {
      setSending(null);
    }
  }

  function remove(reply: QuickReply) {
    modal.confirm({
      message: `Supprimer l’étiquette « ${reply.label} » ?`,
      confirmLabel: "Supprimer",
      cancelLabel: "Annuler",
      onConfirm: async () => {
        await deleteQuickReply(reply.id);
        reload();
      },
    });
  }

  return (
    <div className="flex flex-wrap items-center gap-1.5 px-3 pt-2.5">
      {replies.map((reply) => {
        const color = QUICK_REPLY_COLORS[reply.color] ?? QUICK_REPLY_COLORS.green;
        const media = reply.media.length
          ? reply.media.some((m) => m.kind === "video")
            ? "vidéo"
            : `${reply.media.length} photo${reply.media.length > 1 ? "s" : ""}`
          : null;
        return (
          <span key={reply.id} className="inline-flex items-center">
            <button
              type="button"
              disabled={disabled || sending !== null}
              onClick={() => send(reply)}
              title={reply.body ?? reply.label}
              className="inline-flex min-h-[34px] items-center gap-1.5 rounded-full border px-3 text-xs font-bold text-[#1A1D23] transition-colors hover:brightness-95 disabled:opacity-60"
              style={{ background: `${color}1F`, borderColor: `${color}66` }}
            >
              <span className="h-2 w-2 rounded-full" style={{ background: color }} aria-hidden="true" />
              {sending === reply.id ? "Envoi…" : reply.label}
              {media && <span className="font-normal text-text-muted">· {media}</span>}
            </button>
            {managing && reply.can_edit && (
              <>
                <button type="button" aria-label={`Modifier ${reply.label}`} onClick={() => openQuickReplyEditor(reload, reply)} className="p-1 text-text-muted hover:text-text">
                  <Pencil className="h-3.5 w-3.5" />
                </button>
                <button type="button" aria-label={`Supprimer ${reply.label}`} onClick={() => remove(reply)} className="p-1 text-text-muted hover:text-error">
                  <Trash2 className="h-3.5 w-3.5" />
                </button>
              </>
            )}
          </span>
        );
      })}
      <button
        type="button"
        onClick={() => openQuickReplyEditor(reload)}
        className="inline-flex min-h-[34px] items-center gap-1 rounded-full border border-dashed border-border-strong px-3 text-xs text-text-muted hover:text-text"
      >
        <Plus className="h-3.5 w-3.5" aria-hidden="true" /> Étiquette
      </button>
      {replies.length > 0 && (
        <button type="button" onClick={() => setManaging((m) => !m)} className="px-1 text-xs text-text-muted underline">
          {managing ? "Terminé" : "Gérer"}
        </button>
      )}
    </div>
  );
}
