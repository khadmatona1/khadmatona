"use client";

import Link from "next/link";
import { useCallback, useEffect, useMemo, useState } from "react";
import clsx from "clsx";
import { ChevronLeft, ChevronRight, Plus } from "lucide-react";
import { Alert } from "@/components/ui/alert";
import { modal } from "@/lib/modal";
import { ApiError } from "@/lib/api";
import { deleteSocialPost, listSocialPosts, retrySocialPost } from "@/lib/social-posts";
import { MOROCCO_TZ } from "@/lib/morocco-time";
import type { PostStatus, SocialPost, SocialPostList } from "@/types/social-posts";
import {
  Pill, STATUS_DOT, STATUS_LABELS, STATUS_TONES, TYPE_LABELS, dateTimeLabel, dayKey, postDate, postTitle, timeLabel, useCanPublishSocial,
} from "./social-posts-ui";

const WEEKDAYS = ["Lun", "Mar", "Mer", "Jeu", "Ven", "Sam", "Dim"];
const LIST_FILTERS: [PostStatus | "", string][] = [["", "Tous"], ["scheduled", "Programmés"], ["draft", "Brouillons"], ["published", "Publiés"], ["failed", "Échecs"]];

function todayKey(): string {
  return dayKey(new Date().toISOString());
}

/** The 6×7 (or 5×7) grid of "YYYY-MM-DD" keys for a month, Monday first. */
function monthGrid(year: number, month: number): string[] {
  const first = new Date(Date.UTC(year, month, 1));
  const lead = (first.getUTCDay() + 6) % 7;
  const daysInMonth = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
  const cells = Math.ceil((lead + daysInMonth) / 7) * 7;
  return Array.from({ length: cells }, (_, i) => new Date(Date.UTC(year, month, 1 - lead + i)).toISOString().slice(0, 10));
}

function errorMessage(error: unknown): string {
  return error instanceof ApiError ? error.message : "Une erreur est survenue.";
}

export function SocialPlanningPage() {
  const canPublish = useCanPublishSocial();
  const [cursor, setCursor] = useState(() => {
    const [y, m] = todayKey().split("-").map(Number);
    return { year: y, month: m - 1 };
  });
  const [view, setView] = useState<"month" | "list">("month");
  const [filter, setFilter] = useState<PostStatus | "">("");
  const [data, setData] = useState<SocialPostList | null>(null);
  const [error, setError] = useState<string | null>(null);

  const grid = useMemo(() => monthGrid(cursor.year, cursor.month), [cursor]);
  const monthLabel = new Intl.DateTimeFormat("fr-FR", { month: "long", year: "numeric", timeZone: "UTC" }).format(new Date(Date.UTC(cursor.year, cursor.month, 1)));

  const load = useCallback(() => {
    // A day of margin on each side: the grid is in Morocco time, the API in UTC.
    const from = new Date(`${grid[0]}T00:00:00Z`);
    from.setUTCDate(from.getUTCDate() - 1);
    const to = new Date(`${grid[grid.length - 1]}T23:59:59Z`);
    to.setUTCDate(to.getUTCDate() + 1);
    listSocialPosts({ from: from.toISOString(), to: to.toISOString(), status: view === "list" ? filter : undefined })
      .then((result) => { setData(result); setError(null); })
      .catch((e) => setError(errorMessage(e)));
  }, [grid, view, filter]);

  useEffect(() => { load(); }, [load]);

  // A post being published changes on its own: refresh while one is in flight.
  useEffect(() => {
    if (!data?.posts.some((post) => post.status === "publishing")) return;
    const timer = window.setInterval(load, 10_000);
    return () => window.clearInterval(timer);
  }, [data, load]);

  const byDay = useMemo(() => {
    const map = new Map<string, SocialPost[]>();
    for (const post of data?.posts ?? []) {
      const date = postDate(post);
      if (!date) continue;
      const key = dayKey(date);
      map.set(key, [...(map.get(key) ?? []), post].sort((a, b) => (postDate(a) ?? "").localeCompare(postDate(b) ?? "")));
    }
    return map;
  }, [data]);
  const undated = (data?.posts ?? []).filter((post) => !postDate(post));

  function shiftMonth(delta: number) {
    setCursor(({ year, month }) => {
      const next = new Date(Date.UTC(year, month + delta, 1));
      return { year: next.getUTCFullYear(), month: next.getUTCMonth() };
    });
  }

  function remove(post: SocialPost) {
    modal.confirm({
      message: post.status === "published"
        ? "Retirer ce post de la liste ? Il reste en ligne sur Instagram."
        : "Supprimer ce post ? Il ne sera pas publié.",
      confirmLabel: "Supprimer",
      cancelLabel: "Annuler",
      onConfirm: async () => {
        try { await deleteSocialPost(post.id); load(); } catch (e) { modal.error(errorMessage(e)); }
      },
    });
  }

  async function retry(post: SocialPost) {
    try { await retrySocialPost(post.id); load(); } catch (e) { modal.error(errorMessage(e)); }
  }

  if (!canPublish) return <Alert tone="error">Vous n&apos;avez pas accès à la planification Instagram.</Alert>;

  const counts = data?.counts;
  const today = todayKey();
  const monthPrefix = `${cursor.year}-${String(cursor.month + 1).padStart(2, "0")}`;

  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <p className="text-[0.7rem] font-bold tracking-wide text-gold-primary uppercase">Réseaux sociaux</p>
          <h1 className="font-display text-2xl font-semibold text-text sm:text-3xl">Planification Instagram</h1>
          <p className="mt-1 text-sm text-text-muted">
            {data?.account.connected
              ? <>Compte connecté : <strong className="text-text">{data.account.name}</strong> · connecté par l&apos;Admin</>
              : data ? "Aucun compte Instagram connecté" : "Chargement…"}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <div role="group" aria-label="Vue" className="flex rounded-full border border-border bg-surface p-1">
            {(["month", "list"] as const).map((key) => (
              <button key={key} type="button" onClick={() => setView(key)} aria-pressed={view === key}
                className={clsx("min-h-9 rounded-full px-4 text-[0.82rem] font-semibold", view === key ? "bg-ink text-gold-secondary" : "text-text-muted hover:text-text")}>
                {key === "month" ? "Mois" : "Liste"}
              </button>
            ))}
          </div>
          <Link href="/dashboard/social/new" className="inline-flex min-h-11 items-center gap-2 rounded-full bg-gradient-gold px-5 text-sm font-semibold text-ink shadow-sm hover:brightness-110">
            <Plus className="h-4 w-4" aria-hidden="true" /> Nouveau post
          </Link>
        </div>
      </div>

      {error && <Alert tone="error">{error}</Alert>}
      {data && !data.account.connected && (
        <Alert tone="warning" title="Aucun compte Instagram connecté">
          Les brouillons restent possibles. Pour programmer ou publier, l&apos;Admin doit connecter le compte Meta dans Paramètres › Réseaux sociaux.
        </Alert>
      )}
      {data?.account.connected && !data.account.usable && (
        <Alert tone="error" title="Connexion Instagram expirée">
          Les posts programmés ne partiront pas tant que l&apos;Admin n&apos;a pas reconnecté le compte Meta.
        </Alert>
      )}

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {([["scheduled", "Programmés"], ["published", "Publiés ce mois"], ["draft", "Brouillons"], ["failed", "Échecs à revoir"]] as const).map(([key, label]) => (
          <div key={key} className={clsx("rounded-xl border bg-surface p-4", key === "failed" && (counts?.failed ?? 0) > 0 ? "border-red-500/40" : "border-border")}>
            <p className={clsx("text-xs", key === "failed" && (counts?.failed ?? 0) > 0 ? "text-red-600 dark:text-red-400" : "text-text-muted")}>{label}</p>
            <p className="mt-1 text-2xl font-semibold text-text">{counts ? counts[key] : "—"}</p>
          </div>
        ))}
      </div>

      {view === "month" ? (
        <section aria-label={`Calendrier ${monthLabel}`} className="rounded-2xl border border-border bg-surface p-4">
          <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center gap-2">
              <button type="button" onClick={() => shiftMonth(-1)} aria-label="Mois précédent" className="flex h-10 w-10 items-center justify-center rounded-lg border border-border hover:border-gold-primary"><ChevronLeft className="h-4 w-4 rtl:rotate-180" /></button>
              <h2 className="min-w-40 text-center text-lg font-semibold text-text capitalize">{monthLabel}</h2>
              <button type="button" onClick={() => shiftMonth(1)} aria-label="Mois suivant" className="flex h-10 w-10 items-center justify-center rounded-lg border border-border hover:border-gold-primary"><ChevronRight className="h-4 w-4 rtl:rotate-180" /></button>
            </div>
            <div className="flex flex-wrap gap-3 text-xs text-text-muted">
              {(["scheduled", "published", "draft", "failed"] as const).map((status) => (
                <span key={status} className="flex items-center gap-1.5"><span className={clsx("h-2.5 w-2.5 rounded-sm", STATUS_DOT[status])} />{STATUS_LABELS[status]}</span>
              ))}
            </div>
          </div>
          <div className="overflow-x-auto">
            <div className="min-w-[760px]">
              <div className="grid grid-cols-7 gap-1.5 px-0.5 pb-1.5 text-xs font-semibold text-text-muted">{WEEKDAYS.map((d) => <div key={d}>{d}</div>)}</div>
              <div className="grid grid-cols-7 gap-1.5">
                {grid.map((key) => {
                  const inMonth = key.startsWith(monthPrefix);
                  return (
                    <div key={key} className={clsx("flex min-h-24 flex-col gap-1 rounded-lg border p-1.5", key === today ? "border-2 border-gold-primary" : "border-border", inMonth ? "bg-surface" : "bg-surface-muted")}>
                      <span className={clsx("text-xs font-semibold", inMonth ? "text-text" : "text-text-muted")}>{Number(key.slice(8))}</span>
                      {(byDay.get(key) ?? []).map((post) => (
                        <Link key={post.id} href={`/dashboard/social/${post.id}`} title={`${STATUS_LABELS[post.status]} · ${postTitle(post)}`}
                          className="flex min-w-0 items-center gap-1.5 rounded-md bg-surface-muted px-1.5 py-1 text-[0.7rem] leading-tight text-text hover:ring-1 hover:ring-gold-primary">
                          <span className={clsx("h-2 w-2 shrink-0 rounded-sm", STATUS_DOT[post.status])} />
                          <span className="truncate">{timeLabel(postDate(post) as string)} · {postTitle(post)}</span>
                        </Link>
                      ))}
                    </div>
                  );
                })}
              </div>
            </div>
          </div>
          {undated.length > 0 && (
            <div className="mt-4 border-t border-border pt-3">
              <h3 className="mb-2 text-sm font-semibold text-text">Brouillons sans date</h3>
              <div className="flex flex-wrap gap-2">
                {undated.map((post) => (
                  <Link key={post.id} href={`/dashboard/social/${post.id}`} className="flex items-center gap-2 rounded-lg border border-border px-3 py-2 text-sm text-text hover:border-gold-primary">
                    <span className={clsx("h-2 w-2 rounded-sm", STATUS_DOT[post.status])} />{postTitle(post)}
                  </Link>
                ))}
              </div>
            </div>
          )}
        </section>
      ) : (
        <section aria-label="Tous les posts" className="flex flex-col gap-3">
          <div className="flex flex-wrap gap-2">
            {LIST_FILTERS.map(([key, label]) => (
              <button key={key || "all"} type="button" onClick={() => setFilter(key)} aria-pressed={filter === key}
                className={clsx("min-h-10 rounded-full border px-4 text-sm font-medium", filter === key ? "border-ink bg-ink text-gold-secondary" : "border-border bg-surface text-text hover:border-gold-primary")}>
                {label}
              </button>
            ))}
          </div>
          <div className="overflow-x-auto rounded-2xl border border-border bg-surface">
            <table className="w-full min-w-[860px] text-sm">
              <thead>
                <tr className="bg-surface-muted text-start text-xs text-text-muted">
                  <th className="px-4 py-3 text-start font-semibold">Post</th>
                  <th className="px-3 py-3 text-start font-semibold">Type</th>
                  <th className="px-3 py-3 text-start font-semibold">Date</th>
                  <th className="px-3 py-3 text-start font-semibold">Statut</th>
                  <th className="px-3 py-3 text-start font-semibold">Créé par</th>
                  <th className="px-4 py-3 text-end font-semibold">Actions</th>
                </tr>
              </thead>
              <tbody>
                {(data?.posts ?? []).length === 0 && (
                  <tr><td colSpan={6} className="px-4 py-8 text-center text-text-muted">Aucun post pour ce mois.</td></tr>
                )}
                {(data?.posts ?? []).map((post) => (
                  <tr key={post.id} className="border-t border-border align-middle">
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-3">
                        {post.media[0]?.preview_url
                          // eslint-disable-next-line @next/next/no-img-element -- Cloudinary thumbnail, already resized at the CDN
                          ? <img src={post.media[0].preview_url} alt="" className="h-14 w-11 shrink-0 rounded-md object-cover" />
                          : <span className="h-14 w-11 shrink-0 rounded-md bg-surface-muted" />}
                        <div className="min-w-0">
                          <p className="font-semibold text-text">{postTitle(post)}</p>
                          <p className="max-w-sm truncate text-xs text-text-muted">{(post.caption ?? "").split("\n").slice(1).join(" ")}</p>
                        </div>
                      </div>
                    </td>
                    <td className="px-3 py-3 text-text">{TYPE_LABELS[post.type]}</td>
                    <td className="px-3 py-3 whitespace-nowrap text-text">{dateTimeLabel(postDate(post))}</td>
                    <td className="px-3 py-3">
                      <Pill tone={STATUS_TONES[post.status]}>{STATUS_LABELS[post.status]}</Pill>
                      {post.status === "failed" && post.error_message && <p className="mt-1 max-w-xs text-xs text-red-600 dark:text-red-400">{post.error_message}</p>}
                    </td>
                    <td className="px-3 py-3 text-text">{post.created_by?.name ?? "—"}</td>
                    <td className="px-4 py-3 text-end whitespace-nowrap">
                      <div className="flex justify-end gap-3 text-sm font-semibold">
                        {post.status === "published" && post.permalink && <a href={post.permalink} target="_blank" rel="noreferrer" className="text-gold-primary hover:underline">Voir sur Instagram</a>}
                        {post.status === "failed" && <button type="button" onClick={() => retry(post)} className="text-gold-primary hover:underline">Réessayer</button>}
                        {["draft", "scheduled", "failed"].includes(post.status) && <Link href={`/dashboard/social/${post.id}`} className="text-gold-primary hover:underline">Modifier</Link>}
                        {post.status !== "publishing" && <button type="button" onClick={() => remove(post)} className="text-text-muted hover:text-red-600">Supprimer</button>}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      )}
      <p className="text-xs text-text-muted">Heures affichées à l&apos;heure du Maroc ({MOROCCO_TZ === "UTC" ? "GMT" : MOROCCO_TZ}). Instagram limite un compte à 25 publications par 24 h.</p>
    </div>
  );
}
