"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import clsx from "clsx";
import { ArrowLeft, ArrowRight, Plus, X } from "lucide-react";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { ApiError } from "@/lib/api";
import { modal } from "@/lib/modal";
import { isoToMoroccoLocalInput, moroccoLocalToIso, nowAsMoroccoLocalInput } from "@/lib/morocco-time";
import { createSocialPost, getSocialPost, updateSocialPost, uploadPostMedia } from "@/lib/social-posts";
import { useAuth } from "@/lib/auth-context";
import type { PostAction, PostCrop, PostMedia, PostType, SocialPost } from "@/types/social-posts";
import { Pill, STATUS_LABELS, STATUS_TONES, useCanPublishSocial } from "./social-posts-ui";

const TYPES: { id: PostType; label: string; help: string }[] = [
  { id: "image", label: "Photo", help: "1 image" },
  { id: "carousel", label: "Carrousel", help: "2 à 10 images" },
  { id: "reel", label: "Reel", help: "1 vidéo verticale" },
  { id: "story", label: "Story", help: "1 photo ou 1 vidéo" },
];

const MAX_CAPTION = 2200;
const MAX_HASHTAGS = 30;
const MAX_IMAGE_BYTES = 8 * 1024 * 1024;
const MAX_VIDEO_BYTES = 100 * 1024 * 1024;

interface Uploading { id: string; name: string; progress: number }

function maxMedia(type: PostType): number {
  return type === "carousel" ? 10 : 1;
}

function defaultSchedule(): string {
  // Tomorrow 19:00 Morocco time: the usual evening slot.
  const tomorrow = new Date(Date.now() + 24 * 3600 * 1000).toISOString();
  return `${isoToMoroccoLocalInput(tomorrow).slice(0, 10)}T19:00`;
}

export function PostComposer({ postId }: { postId?: number }) {
  const router = useRouter();
  const { user } = useAuth();
  const canPublish = useCanPublishSocial();
  const fileInput = useRef<HTMLInputElement>(null);

  const [existing, setExisting] = useState<SocialPost | null>(null);
  const [loading, setLoading] = useState(postId !== undefined);
  const [type, setType] = useState<PostType>("carousel");
  const [media, setMedia] = useState<PostMedia[]>([]);
  const [uploads, setUploads] = useState<Uploading[]>([]);
  const [caption, setCaption] = useState("");
  const [crop, setCrop] = useState<PostCrop>("4:5");
  const [when, setWhen] = useState<"now" | "later">("later");
  const [scheduledAt, setScheduledAt] = useState(defaultSchedule);
  const [saving, setSaving] = useState<PostAction | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (postId === undefined) return;
    getSocialPost(postId)
      .then((post) => {
        setExisting(post);
        setType(post.type);
        setMedia(post.media);
        setCaption(post.caption ?? "");
        setCrop(post.crop);
        if (post.scheduled_at && new Date(post.scheduled_at) > new Date()) setScheduledAt(isoToMoroccoLocalInput(post.scheduled_at));
      })
      .catch(() => setError("Post introuvable."))
      .finally(() => setLoading(false));
  }, [postId]);

  const hashtags = (caption.match(/#[\p{L}\p{N}_]+/gu) ?? []).length;
  const editable = !existing || ["draft", "scheduled", "failed"].includes(existing.status);
  const IMAGES = "image/jpeg,image/png,image/webp";
  const VIDEOS = "video/mp4,video/quicktime";
  const accept = type === "reel" ? VIDEOS : type === "story" ? `${IMAGES},${VIDEOS}` : IMAGES;
  const isStory = type === "story";
  const slotsLeft = maxMedia(type) - media.length - uploads.length;

  function changeType(next: PostType) {
    if (next === type) return;
    // Keep what still fits the new type (a Story takes a photo or a video).
    const fits = (item: PostMedia) => next === "story" || (item.kind === "video") === (next === "reel");
    setMedia((current) => current.filter(fits).slice(0, maxMedia(next)));
    setType(next);
  }

  async function addFiles(files: FileList | null) {
    if (!files) return;
    const picked = Array.from(files).slice(0, Math.max(0, slotsLeft));
    for (const file of picked) {
      const isVideo = file.type.startsWith("video/");
      if (type !== "story" && isVideo !== (type === "reel")) { modal.error(type === "reel" ? "Un Reel se fait avec une vidéo." : "Ce type de post se fait avec des images."); continue; }
      if (file.size > (isVideo ? MAX_VIDEO_BYTES : MAX_IMAGE_BYTES)) { modal.error(`${file.name} est trop lourd (max ${isVideo ? "100" : "8"} Mo).`); continue; }

      const id = `${file.name}-${Date.now()}-${Math.random()}`;
      setUploads((current) => [...current, { id, name: file.name, progress: 0 }]);
      try {
        const item = await uploadPostMedia(file, (progress) => setUploads((current) => current.map((u) => (u.id === id ? { ...u, progress } : u))));
        setMedia((current) => [...current, item]);
      } catch (e) {
        modal.error(e instanceof Error ? e.message : "Téléversement impossible.");
      } finally {
        setUploads((current) => current.filter((u) => u.id !== id));
      }
    }
    if (fileInput.current) fileInput.current.value = "";
  }

  function move(index: number, delta: number) {
    setMedia((current) => {
      const next = [...current];
      const target = index + delta;
      if (target < 0 || target >= next.length) return current;
      [next[index], next[target]] = [next[target], next[index]];
      return next;
    });
  }

  async function save(action: PostAction) {
    setError(null);
    setSaving(action);
    const values = {
      type, caption: isStory ? "" : caption, crop, media, action,
      scheduled_at: action === "schedule" ? moroccoLocalToIso(scheduledAt) : null,
    };
    try {
      const saved = existing ? await updateSocialPost(existing.id, values) : await createSocialPost(values);
      modal.success(
        action === "draft" ? "Brouillon enregistré."
          : action === "schedule" ? "Post programmé. Il sera publié automatiquement."
            : saved.status === "published" ? "Post publié sur Instagram." : "Publication en cours sur Instagram…",
      );
      router.push("/dashboard/social");
    } catch (e) {
      setError(e instanceof ApiError ? e.message : "Enregistrement impossible.");
    } finally {
      setSaving(null);
    }
  }

  if (!canPublish) return <Alert tone="error">Vous n&apos;avez pas accès à la planification Instagram.</Alert>;
  if (loading) return <p className="text-sm text-text-muted">Chargement…</p>;

  const firstPreview = media[0]?.preview_url;
  const ctaLabel = when === "later"
    ? `Programmer le ${scheduledAt.slice(8, 10)}/${scheduledAt.slice(5, 7)} à ${scheduledAt.slice(11, 16)}`
    : "Publier maintenant";

  return (
    <div className="mx-auto flex w-full max-w-6xl flex-col gap-5">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <Link href="/dashboard/social" className="text-sm text-gold-primary hover:underline">‹ Planification</Link>
          <h1 className="mt-1 font-display text-2xl font-semibold text-text sm:text-3xl">{existing ? "Modifier le post" : "Nouveau post Instagram"}</h1>
        </div>
        <div className="flex items-center gap-3 text-sm text-text-muted">
          {existing && <Pill tone={STATUS_TONES[existing.status]}>{STATUS_LABELS[existing.status]}</Pill>}
          <span>Créé par <strong className="text-text">{existing?.created_by?.name ?? user?.name}</strong></span>
        </div>
      </div>

      {existing?.status === "failed" && existing.error_message && <Alert tone="error" title="La publication a échoué">{existing.error_message}</Alert>}
      {!editable && <Alert tone="info">Ce post est {existing?.status === "published" ? "déjà publié" : "en cours de publication"} : il ne peut plus être modifié.</Alert>}
      {error && <Alert tone="error">{error}</Alert>}

      <div className="flex flex-wrap items-start gap-5">
        <fieldset disabled={!editable || saving !== null} className="flex min-w-0 flex-[999_1_560px] flex-col gap-4">
          <section className="flex flex-col gap-3 rounded-2xl border border-border bg-surface p-5">
            <h2 className="text-base font-semibold text-text">1. Type de publication</h2>
            <div role="radiogroup" aria-label="Type" className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
              {TYPES.map((option) => (
                <button key={option.id} type="button" role="radio" aria-checked={type === option.id} onClick={() => changeType(option.id)}
                  className={clsx("flex min-h-11 flex-col items-start gap-0.5 rounded-xl px-3.5 py-3 text-start", type === option.id ? "border-2 border-gold-primary bg-gold-primary/10" : "border border-border hover:border-gold-primary")}>
                  <span className="text-sm font-semibold text-text">{option.label}</span>
                  <span className="text-xs text-text-muted">{option.help}</span>
                </button>
              ))}
            </div>
          </section>

          <section className="flex flex-col gap-3 rounded-2xl border border-border bg-surface p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-base font-semibold text-text">2. Médias</h2>
              {type !== "reel" && !isStory && (
                <label className="flex items-center gap-2 text-sm text-text-muted">
                  Cadrage
                  <select value={crop} onChange={(e) => setCrop(e.target.value as PostCrop)} className="min-h-10 rounded-md border border-border-strong bg-surface px-2 text-text">
                    <option value="4:5">Portrait 4:5</option>
                    <option value="1:1">Carré 1:1</option>
                  </select>
                </label>
              )}
            </div>
            <div className="flex flex-wrap gap-2.5">
              {media.map((item, index) => (
                <div key={item.ref} className="group relative h-28 w-24 overflow-hidden rounded-xl bg-surface-muted">
                  {item.preview_url
                    // eslint-disable-next-line @next/next/no-img-element -- Cloudinary thumbnail, already resized at the CDN
                    ? <img src={item.preview_url} alt={`Média ${index + 1}`} className="h-full w-full object-cover" />
                    : <span className="flex h-full items-center justify-center text-xs text-text-muted">{item.kind === "video" ? "Vidéo" : "Image"}</span>}
                  <span className="absolute start-1.5 top-1.5 rounded-md bg-ink/80 px-1.5 text-[0.7rem] text-white">{index + 1}</span>
                  <button type="button" onClick={() => setMedia((current) => current.filter((_, i) => i !== index))} aria-label={`Retirer le média ${index + 1}`}
                    className="absolute end-1 top-1 flex h-7 w-7 items-center justify-center rounded-full bg-ink/80 text-white hover:bg-red-600"><X className="h-3.5 w-3.5" /></button>
                  {media.length > 1 && (
                    <div className="absolute inset-x-1 bottom-1 flex justify-between">
                      <button type="button" onClick={() => move(index, -1)} disabled={index === 0} aria-label="Déplacer avant" className="flex h-7 w-7 items-center justify-center rounded-full bg-ink/80 text-white disabled:opacity-30"><ArrowLeft className="h-3.5 w-3.5 rtl:rotate-180" /></button>
                      <button type="button" onClick={() => move(index, 1)} disabled={index === media.length - 1} aria-label="Déplacer après" className="flex h-7 w-7 items-center justify-center rounded-full bg-ink/80 text-white disabled:opacity-30"><ArrowRight className="h-3.5 w-3.5 rtl:rotate-180" /></button>
                    </div>
                  )}
                </div>
              ))}
              {uploads.map((upload) => (
                <div key={upload.id} className="flex h-28 w-24 flex-col items-center justify-center gap-2 rounded-xl border border-border bg-surface-muted p-2 text-center">
                  <span className="text-xs font-semibold text-text">{Math.round(upload.progress * 100)} %</span>
                  <span className="h-1.5 w-full overflow-hidden rounded-full bg-border"><span className="block h-full bg-gold-primary" style={{ width: `${Math.round(upload.progress * 100)}%` }} /></span>
                  <span className="w-full truncate text-[0.65rem] text-text-muted">{upload.name}</span>
                </div>
              ))}
              {slotsLeft > 0 && (
                <button type="button" onClick={() => fileInput.current?.click()}
                  className="flex h-28 w-24 flex-col items-center justify-center gap-1.5 rounded-xl border-2 border-dashed border-border-strong text-xs font-medium text-text-muted hover:border-gold-primary hover:text-gold-primary">
                  <Plus className="h-5 w-5" aria-hidden="true" />Ajouter
                </button>
              )}
              <input ref={fileInput} type="file" accept={accept} multiple={type === "carousel"} className="hidden" onChange={(e) => addFiles(e.target.files)} />
            </div>
            <p className="text-xs text-text-muted">
              {isStory
                ? "Une photo (recadrée en plein écran 9:16) ou une vidéo MP4 verticale (coupée à 59 secondes si elle est plus longue). Une Story disparaît après 24 h."
                : type === "reel"
                ? "Vidéo MP4 verticale (9:16), 3 à 90 secondes, 100 Mo max."
                : "JPG, PNG ou WebP jusqu'à 8 Mo. Les images sont recadrées au format choisi."}
              {type === "carousel" && " Utilisez les flèches pour changer l'ordre."}
            </p>
          </section>

          <section className="flex flex-col gap-2 rounded-2xl border border-border bg-surface p-5">
            <h2 className="text-base font-semibold text-text"><label htmlFor="post-caption">3. Légende</label></h2>
            {isStory ? (
              <p className="text-sm text-text-muted">Instagram n&apos;affiche pas de légende sur une Story : mettez le texte directement dans l&apos;image ou la vidéo.</p>
            ) : (<>
            <textarea id="post-caption" rows={7} value={caption} maxLength={MAX_CAPTION} onChange={(e) => setCaption(e.target.value)}
              placeholder="Décrivez le bien ou le message, puis ajoutez vos hashtags…"
              className="w-full resize-y rounded-xl border border-border-strong bg-surface p-3 text-sm leading-relaxed text-text" />
            <div className="flex flex-wrap justify-between gap-2 text-xs">
              <span className={hashtags > MAX_HASHTAGS ? "font-semibold text-red-600" : "text-text-muted"}>{hashtags} hashtag{hashtags > 1 ? "s" : ""} / {MAX_HASHTAGS} max</span>
              <span className="text-text-muted">{caption.length} / {MAX_CAPTION} caractères</span>
            </div>
            </>)}
          </section>

          <section className="flex flex-col gap-3 rounded-2xl border border-border bg-surface p-5">
            <h2 className="text-base font-semibold text-text">4. Quand publier ?</h2>
            <div role="radiogroup" aria-label="Moment" className="flex flex-wrap gap-2">
              {([["now", "Publier maintenant"], ["later", "Programmer"]] as const).map(([key, label]) => (
                <button key={key} type="button" role="radio" aria-checked={when === key} onClick={() => setWhen(key)}
                  className={clsx("min-h-11 rounded-full px-4 text-sm font-medium", when === key ? "bg-ink text-gold-secondary" : "border border-border text-text hover:border-gold-primary")}>
                  {label}
                </button>
              ))}
            </div>
            {when === "later" && (
              <div className="flex flex-wrap items-end gap-3">
                <label className="flex flex-col gap-1.5 text-sm font-medium text-text">
                  Date et heure (Maroc)
                  <input type="datetime-local" value={scheduledAt} min={nowAsMoroccoLocalInput()} onChange={(e) => setScheduledAt(e.target.value)}
                    className="min-h-11 rounded-md border border-border-strong bg-surface px-3 text-text" />
                </label>
                <span className="pb-3 text-xs text-text-muted">Meilleures heures : 12:30 · 19:00</span>
              </div>
            )}
          </section>

          <div className="flex flex-wrap justify-end gap-2.5">
            <Button type="button" variant="secondary" isLoading={saving === "draft"} onClick={() => save("draft")} disabled={uploads.length > 0}>Enregistrer en brouillon</Button>
            <Button type="button" isLoading={saving === "schedule" || saving === "publish_now"} disabled={uploads.length > 0 || media.length === 0}
              onClick={() => (when === "later" ? save("schedule") : modal.confirm({
                message: "Publier ce post sur Instagram maintenant ?",
                confirmLabel: "Publier",
                cancelLabel: "Annuler",
                onConfirm: () => save("publish_now"),
              }))}>
              {ctaLabel}
            </Button>
          </div>
        </fieldset>

        <aside aria-label="Aperçu Instagram" className="flex w-full flex-[1_1_300px] flex-col gap-2.5 lg:max-w-[340px]">
          <p className="text-sm font-semibold text-text-muted">Aperçu</p>
          <div className="overflow-hidden rounded-2xl border border-border bg-surface">
            <div className="flex items-center gap-2.5 px-3.5 py-3">
              <span className="flex h-8 w-8 items-center justify-center rounded-full bg-ink text-sm font-bold text-gold-secondary">K</span>
              <span className="text-sm font-semibold text-text">khadmatona</span>
            </div>
            <div className={clsx("relative w-full bg-surface-muted", type === "reel" || isStory ? "aspect-[9/16]" : crop === "1:1" ? "aspect-square" : "aspect-[4/5]")}>
              {firstPreview
                // eslint-disable-next-line @next/next/no-img-element -- Cloudinary thumbnail
                ? <img src={firstPreview} alt="" className="h-full w-full object-cover" />
                : <span className="flex h-full items-center justify-center text-xs text-text-muted">Ajoutez un média</span>}
              <span className="absolute end-2.5 top-2.5 rounded-lg bg-ink/70 px-2 py-0.5 text-xs text-white">
                {type === "reel" ? "Reel" : isStory ? "Story" : type === "carousel" ? `1/${Math.max(media.length, 1)}` : "Photo"}
              </span>
            </div>
            {!isStory && (
              <p className="px-3.5 py-3 text-sm leading-snug whitespace-pre-line text-text">
                <strong>khadmatona</strong> {caption.length > 160 ? `${caption.slice(0, 160)}… ` : caption}
                {caption.length > 160 && <span className="text-text-muted">plus</span>}
              </p>
            )}
          </div>
          <p className="rounded-xl bg-gold-primary/10 p-3 text-xs leading-relaxed text-text">
            Le post est publié automatiquement sur le compte Instagram connecté par l&apos;Admin. Vous pouvez le modifier ou le supprimer jusqu&apos;à l&apos;heure prévue.
          </p>
        </aside>
      </div>
    </div>
  );
}
