"use client";

import { useAuth } from "@/lib/auth-context";
import { MOROCCO_TZ } from "@/lib/morocco-time";
import type { Tone } from "@/components/finance/module/finance-ui";
import type { PostStatus, PostType, SocialPost } from "@/types/social-posts";

export { Pill } from "@/components/finance/module/finance-ui";

export const STATUS_LABELS: Record<PostStatus, string> = {
  draft: "Brouillon",
  scheduled: "Programmé",
  publishing: "Publication…",
  published: "Publié",
  failed: "Échec",
};

export const STATUS_TONES: Record<PostStatus, Tone> = {
  draft: "gray",
  scheduled: "gold",
  publishing: "blue",
  published: "green",
  failed: "red",
};

/** Dot / bar colours in the calendar (readable in light and dark mode). */
export const STATUS_DOT: Record<PostStatus, string> = {
  draft: "bg-stone-400",
  scheduled: "bg-gold-primary",
  publishing: "bg-sky-500",
  published: "bg-emerald-600",
  failed: "bg-red-600",
};

export const TYPE_LABELS: Record<PostType, string> = { image: "Photo", carousel: "Carrousel", reel: "Reel", story: "Story" };

/** Admins, and collaborators the Admin ticked "Réseaux sociaux" for. */
export function useCanPublishSocial(): boolean {
  const { user } = useAuth();
  return (user?.roles?.includes("Admin") ?? false) || user?.can_publish_social === true;
}

/** The date a post sits on in the calendar: when it went out, else when it's planned. */
export function postDate(post: SocialPost): string | null {
  return post.published_at ?? post.scheduled_at;
}

/** "YYYY-MM-DD" of an instant, in Morocco time. */
export function dayKey(iso: string): string {
  return new Intl.DateTimeFormat("en-CA", { timeZone: MOROCCO_TZ, year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date(iso));
}

export function timeLabel(iso: string): string {
  return new Intl.DateTimeFormat("fr-FR", { timeZone: MOROCCO_TZ, hour: "2-digit", minute: "2-digit" }).format(new Date(iso));
}

export function dateTimeLabel(iso: string | null): string {
  if (!iso) return "—";
  return new Intl.DateTimeFormat("fr-FR", { timeZone: MOROCCO_TZ, day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" }).format(new Date(iso));
}

/** A short title for a post: its caption's first line. */
export function postTitle(post: SocialPost): string {
  const first = (post.caption ?? "").split("\n")[0].trim();
  if (first === "") return `${TYPE_LABELS[post.type]} sans légende`;
  return first.length > 60 ? `${first.slice(0, 57)}…` : first;
}
