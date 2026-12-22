"use client";

import { useCallback, useEffect, useState } from "react";
import { CalendarSync as CalendarIcon, Copy, RefreshCw, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { ApiError } from "@/lib/api";
import { addCalendarFeed, getCalendarSync, removeCalendarFeed, syncCalendars, type CalendarSync } from "@/lib/rental";

const CHANNELS = [
  { value: "airbnb", label: "Airbnb" },
  { value: "booking", label: "Booking.com" },
  { value: "other", label: "Autre (Vrbo, Google Agenda...)" },
];

const when = (iso: string | null) =>
  iso ? new Intl.DateTimeFormat("fr-FR", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit", timeZone: "Africa/Casablanca" }).format(new Date(iso)) : "jamais";
const day = (d: string) => new Intl.DateTimeFormat("fr-FR", { day: "2-digit", month: "short", timeZone: "UTC" }).format(new Date(`${d}T00:00:00Z`));

/**
 * Airbnb / Booking.com calendar sync of one managed property: the link to paste
 * in Airbnb / Booking ("Importer un calendrier") and their links to import here.
 */
export function CalendarSyncPanel({ id, title, canEdit }: { id: number; title: string; canEdit: boolean }) {
  const [data, setData] = useState<CalendarSync | null>(null);
  const [error, setError] = useState("");
  const [channel, setChannel] = useState("airbnb");
  const [url, setUrl] = useState("");
  const [busy, setBusy] = useState(false);
  const [copied, setCopied] = useState(false);

  const run = useCallback(async (action: () => Promise<CalendarSync>) => {
    setBusy(true);
    setError("");
    try {
      setData(await action());
      return true;
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : "Erreur, réessayez.");
      return false;
    } finally {
      setBusy(false);
    }
  }, []);

  useEffect(() => {
    let cancelled = false;
    getCalendarSync(id)
      .then((result) => { if (!cancelled) setData(result); })
      .catch((caught) => { if (!cancelled) setError(caught instanceof ApiError ? caught.message : "Erreur, réessayez."); });
    return () => { cancelled = true; };
  }, [id]);

  async function add(event: React.FormEvent) {
    event.preventDefault();
    if (await run(() => addCalendarFeed(id, channel, url.trim()))) setUrl("");
  }

  async function copy() {
    if (!data) return;
    await navigator.clipboard.writeText(data.export_url);
    setCopied(true);
    window.setTimeout(() => setCopied(false), 2000);
  }

  return (
    <div className="flex flex-col gap-5 text-sm">
      <div className="flex items-center gap-2">
        <CalendarIcon className="h-5 w-5 text-gold-primary" />
        <h2 className="text-lg font-semibold text-text">Calendriers Airbnb / Booking · {title}</h2>
      </div>

      {error && <p role="alert" className="rounded-lg bg-error/10 px-3 py-2 text-error">{error}</p>}
      {!data ? (
        <p className="text-text-muted">Chargement…</p>
      ) : (
        <>
          <section className="rounded-xl border border-border p-4">
            <p className="font-semibold text-text">1. Lien Khadmatona à coller dans Airbnb et Booking</p>
            <p className="mt-1 text-xs text-text-muted">
              Airbnb : Calendrier › Disponibilités › Synchroniser les calendriers › Importer. Booking.com : Tarifs et disponibilités › Synchroniser les calendriers › Importer.
              Une réservation faite ici ferme alors les dates chez eux, et une annulation les rouvre.
              Reliez aussi Airbnb et Booking.com directement entre eux.
            </p>
            <div className="mt-3 flex gap-2">
              <input readOnly value={data.export_url} onFocus={(e) => e.currentTarget.select()} className="min-w-0 flex-1 rounded-lg border border-border bg-surface-muted px-3 py-2 font-mono text-xs" />
              <Button type="button" size="sm" variant="secondary" onClick={copy}>
                <Copy className="me-1 h-4 w-4" />
                {copied ? "Copié" : "Copier"}
              </Button>
            </div>
          </section>

          <section className="rounded-xl border border-border p-4">
            <div className="flex items-center justify-between gap-2">
              <p className="font-semibold text-text">2. Liens Airbnb / Booking importés ici (toutes les 15 min)</p>
              {data.feeds.length > 0 && (
                <Button type="button" size="sm" variant="secondary" disabled={busy} onClick={() => run(() => syncCalendars(id))}>
                  <RefreshCw className="me-1 h-4 w-4" />
                  Synchroniser
                </Button>
              )}
            </div>
            <p className="mt-1 text-xs text-text-muted">
              Airbnb : Synchroniser les calendriers › Exporter le calendrier. Booking.com : Synchroniser les calendriers › Exporter. Les dates réservées là-bas sont fermées sur le site.
            </p>
            <ul className="mt-3 flex flex-col gap-2">
              {data.feeds.length === 0 && <li className="text-text-muted">Aucun lien pour l&apos;instant.</li>}
              {data.feeds.map((feed) => (
                <li key={feed.id} className="flex items-start justify-between gap-3 rounded-lg bg-surface-muted px-3 py-2">
                  <div className="min-w-0">
                    <p className="font-semibold text-text">{feed.channel_label} <span className="font-normal text-text-muted">· {feed.url_preview}</span></p>
                    <p className={`text-xs ${feed.last_error ? "text-error" : "text-text-muted"}`}>
                      {feed.last_error ? `Erreur : ${feed.last_error}` : `${feed.blocks_count} réservation(s) à venir · synchro ${when(feed.last_synced_at)}`}
                    </p>
                  </div>
                  {canEdit && (
                    <button type="button" aria-label="Retirer ce lien" disabled={busy} onClick={() => run(() => removeCalendarFeed(id, feed.id))} className="rounded p-1 text-error hover:bg-error/10">
                      <Trash2 className="h-4 w-4" />
                    </button>
                  )}
                </li>
              ))}
            </ul>
            {canEdit && (
              <form onSubmit={add} className="mt-3 grid gap-2 sm:grid-cols-[150px_1fr_auto]">
                <select value={channel} onChange={(e) => setChannel(e.target.value)} className="rounded-lg border border-border bg-surface px-2 py-2" aria-label="Plateforme">
                  {CHANNELS.map((c) => <option key={c.value} value={c.value}>{c.label}</option>)}
                </select>
                <input aria-label="Lien iCal (.ics)" className="min-w-0 rounded-lg border border-border bg-surface px-3 py-2" placeholder="https://www.airbnb.com/calendar/ical/….ics" value={url} onChange={(e) => setUrl(e.target.value)} required />
                <Button type="submit" size="sm" isLoading={busy} disabled={!url.trim().startsWith("https://")}>Ajouter</Button>
              </form>
            )}
          </section>

          <section>
            <p className="font-semibold text-text">Dates déjà prises</p>
            {data.taken.length === 0 ? (
              <p className="text-text-muted">Aucune.</p>
            ) : (
              <p className="mt-1 flex flex-wrap gap-1.5">
                {data.taken.map((range) => (
                  <span key={`${range.start}-${range.end}`} className="rounded-full bg-gold-primary/10 px-2.5 py-0.5 text-xs">{day(range.start)} → {day(range.end)}</span>
                ))}
              </p>
            )}
          </section>
        </>
      )}
    </div>
  );
}
