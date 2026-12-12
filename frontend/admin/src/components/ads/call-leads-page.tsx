"use client";

import { useEffect, useState } from "react";
import clsx from "clsx";
import { CalendarClock, Check, CheckCircle2, Copy, PhoneCall, PhoneMissed, Search, UserPlus, XCircle } from "lucide-react";
import { assignCallLeads, getProspect, listCallLeads, recordCallOutcome } from "@/lib/ads";
import { Skeleton } from "@/components/ui/skeleton";
import type { CallLeadList, CallLeadRow, CallOutcome, CallTab, Prospect } from "@/types/ads";
import { AdsShell, ErrorNote, Pill, PlatformLogo, adsModal, dateTime, inputClass, useLoader } from "./ads-ui";
import { STATUS_TONE } from "./prospect-panel";

const TABS: { key: CallTab; label: string; dot: string }[] = [
  { key: "new", label: "Nouveaux", dot: "bg-[#0866FF]" },
  { key: "no_answer", label: "Pas répondu", dot: "bg-[#8A919C]" },
  { key: "callback", label: "À rappeler", dot: "bg-[#FFC629]" },
  { key: "qualified", label: "Qualifiés", dot: "bg-[#16A34A]" },
  { key: "disqualified", label: "Non qualifiés", dot: "bg-[#DC2626]" },
  { key: "all", label: "Tous", dot: "bg-[#1A1D23]" },
];

const OUTCOMES: { key: CallOutcome; label: string; icon: typeof Check; active: string }[] = [
  { key: "qualified", label: "Qualifié", icon: CheckCircle2, active: "border-[#16A34A] bg-[#E8F7EE] text-[#126B34]" },
  { key: "no_answer", label: "Pas répondu", icon: PhoneMissed, active: "border-[#8A919C] bg-[#F1F2F4] text-[#3A404B]" },
  { key: "callback", label: "À rappeler", icon: CalendarClock, active: "border-[#E0A800] bg-[#FFF6DB] text-[#7A5600]" },
  { key: "disqualified", label: "Non qualifié", icon: XCircle, active: "border-[#DC2626] bg-[#FDECEC] text-[#9B1C1C]" },
];

const PLATFORM_NAMES: Record<string, string> = { facebook: "Facebook", instagram: "Instagram", messenger: "Messenger", whatsapp: "WhatsApp" };

const OUTCOME_LABEL: Record<string, string> = { qualified: "Qualifié", no_answer: "Pas répondu", callback: "À rappeler", disqualified: "Non qualifié" };

const STATUS_LABEL: Record<string, string> = {
  new: "Nouveau", to_contact: "À contacter", no_answer: "Pas répondu", callback: "À rappeler", contacted: "Contacté", qualifying: "En qualification",
  qualified: "Qualifié", disqualified: "Non qualifié", appointment: "RDV", visited: "Visite", negotiation: "Négociation", converted: "Client", lost: "Perdu",
};

/** Phone shown the Moroccan way: +212 6 60 62 86 93. */
function prettyPhone(phone: string | null) {
  if (!phone) return "—";
  const m = phone.match(/^\+212(\d)(\d{2})(\d{2})(\d{2})(\d{2})$/);
  return m ? `+212 ${m[1]} ${m[2]} ${m[3]} ${m[4]} ${m[5]}` : phone;
}

const fieldLabel = (name: string) => {
  const known: Record<string, string> = { full_name: "Nom complet", phone_number: "Téléphone", email: "E-mail", city: "Ville", service: "Service", first_name: "Prénom", last_name: "Nom" };
  return known[name] ?? name.replace(/_/g, " ").replace(/\s*\?$/, " ?");
};

function localInput(date: Date) {
  const pad = (n: number) => String(n).padStart(2, "0");
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function LeadDetail({ id, list, onChanged }: { id: number; list: CallLeadList; onChanged: () => void }) {
  const lead = useLoader(`call-lead:${id}`, () => getProspect(id));
  const [outcome, setOutcome] = useState<CallOutcome | null>(null);
  const [callbackAt, setCallbackAt] = useState(() => { const d = new Date(Date.now() + 86400000); d.setHours(10, 0, 0, 0); return localInput(d); });
  const [reason, setReason] = useState("");
  const [comment, setComment] = useState("");
  const [assignPick, setAssignTo] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [copied, setCopied] = useState(false);


  if (lead.error) return <ErrorNote message={lead.error} />;
  if (!lead.data) return <Skeleton className="h-96" />;
  const p: Prospect = lead.data;
  const digits = (p.phone ?? "").replace(/\D/g, "");
  const assignTo = assignPick ?? (p.assigned_user_id ? String(p.assigned_user_id) : "");
  const calls = ((p.qualification as Record<string, unknown>)?.calls as { at: string; by: string; outcome: string; comment: string | null }[] | undefined) ?? [];

  const save = async () => {
    if (!outcome) return;
    setBusy(true); setError("");
    try {
      await recordCallOutcome(p.id, {
        outcome,
        callback_at: outcome === "callback" ? new Date(callbackAt).toISOString() : undefined,
        disqualification_reason: outcome === "disqualified" ? reason : undefined,
        comment: comment || undefined,
      });
      setOutcome(null); setComment("");
      lead.reload(); onChanged();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Enregistrement impossible.");
    } finally { setBusy(false); }
  };

  const assign = async () => {
    setBusy(true); setError("");
    try { await assignCallLeads([p.id], assignTo ? Number(assignTo) : null); setAssignTo(null); lead.reload(); onChanged(); }
    catch (e) { setError(e instanceof Error ? e.message : "Assignation impossible."); }
    finally { setBusy(false); }
  };

  return (
    <div className="flex flex-col gap-4 text-sm">
      <div className="rounded-2xl bg-[#0F1B33] p-4 text-white">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p dir="ltr" className="text-2xl font-extrabold tracking-wide tabular-nums">{prettyPhone(p.phone)}</p>
            <p className="mt-1 text-xs text-white/70">Arrivé le {dateTime(p.first_contact_at)}{p.name ? ` · ${p.name}` : ""}</p>
          </div>
          <Pill tone={STATUS_TONE[p.status]}>{STATUS_LABEL[p.status] ?? p.status_label}</Pill>
        </div>
        <div className="mt-4 flex flex-wrap gap-2">
          <a href={`tel:${p.phone ?? ""}`} className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-[#FFC629] px-5 font-bold text-[#1A1D23]"><PhoneCall className="h-4 w-4" />Appeler</a>
          <a href={`https://wa.me/${digits}`} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-[#25D366] px-4 font-bold text-white"><PlatformLogo platform="whatsapp" size={16} />WhatsApp</a>
          <button type="button" onClick={() => { navigator.clipboard?.writeText(p.phone ?? ""); setCopied(true); setTimeout(() => setCopied(false), 1500); }}
            className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-white/10 px-4 font-semibold text-white hover:bg-white/20">{copied ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}{copied ? "Copié" : "Copier"}</button>
        </div>
        {p.call_attempts ? <p className="mt-3 text-xs text-white/70">{p.call_attempts} appel(s) · dernier {dateTime(p.last_call_at)}{p.callback_at ? ` · rappel prévu ${dateTime(p.callback_at)}` : ""}</p> : null}
      </div>

      <section>
        <h3 className="mb-2 font-bold">Résultat de l’appel</h3>
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
          {OUTCOMES.map((o) => (
            <button key={o.key} type="button" onClick={() => setOutcome(o.key)}
              className={clsx("flex min-h-14 flex-col items-center justify-center gap-1 rounded-xl border-2 px-2 text-xs font-bold transition", outcome === o.key ? o.active : "border-[#E4E7EC] bg-white text-[#3A404B] hover:border-[#C9CDD4]")}>
              <o.icon className="h-5 w-5" />{o.label}
            </button>
          ))}
        </div>
        {outcome === "callback" && (
          <label className="mt-3 block text-xs font-semibold text-[#5F6672]">Rappeler le
            <input type="datetime-local" value={callbackAt} onChange={(e) => setCallbackAt(e.target.value)} className={`${inputClass} mt-1`} />
          </label>
        )}
        {outcome === "disqualified" && (
          <label className="mt-3 block text-xs font-semibold text-[#5F6672]">Motif
            <select value={reason} onChange={(e) => setReason(e.target.value)} className={`${inputClass} mt-1`}>
              <option value="">Choisir…</option>
              {list.reasons.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
            </select>
          </label>
        )}
        {outcome && (
          <>
            <textarea value={comment} onChange={(e) => setComment(e.target.value)} rows={2} placeholder="Note (optionnel) : budget, quartier, besoin…" className={`${inputClass} mt-3 py-2`} />
            <button type="button" disabled={busy || (outcome === "disqualified" && !reason)} onClick={save}
              className="mt-2 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-[#1A1D23] font-bold text-white disabled:opacity-40">Enregistrer</button>
          </>
        )}
        <ErrorNote message={error} />
      </section>

      {list.can_assign && (
        <section className="flex flex-wrap items-end gap-2 rounded-xl border border-[#EDF0F4] bg-[#F8F9FB] p-3">
          <label className="min-w-[180px] flex-1 text-xs font-semibold text-[#5F6672]">Commercial
            <select value={assignTo} onChange={(e) => setAssignTo(e.target.value)} className={`${inputClass} mt-1`}>
              <option value="">Non assigné</option>
              {list.commercials.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          </label>
          <button type="button" disabled={busy || assignTo === (p.assigned_user_id ? String(p.assigned_user_id) : "")} onClick={assign}
            className="inline-flex min-h-10 items-center gap-2 rounded-lg bg-[#FFC629] px-4 font-bold text-[#1A1D23] disabled:opacity-40"><UserPlus className="h-4 w-4" />Assigner</button>
          {p.assigned_at && <p className="w-full text-xs text-[#5F6672]">Assigné à {p.assigned_user_name ?? "—"} le {dateTime(p.assigned_at)}</p>}
        </section>
      )}

      <section>
        <h3 className="mb-2 font-bold">Réponses du formulaire</h3>
        {p.form_answers && p.form_answers.length > 0 ? (
          <dl className="divide-y divide-[#EDF0F4] rounded-xl border border-[#EDF0F4]">
            {p.form_answers.map((a, i) => (
              <div key={i} className="grid grid-cols-[minmax(0,1fr)_minmax(0,1.3fr)] gap-3 px-3 py-2">
                <dt className="text-xs text-[#5F6672]" dir="auto">{fieldLabel(a.name)}</dt>
                <dd className="font-semibold break-words" dir="auto">{a.value || "—"}</dd>
              </div>
            ))}
          </dl>
        ) : <p className="text-xs text-[#5F6672]">Les réponses arrivent avec la prochaine synchronisation Meta.</p>}
      </section>

      <section className="rounded-xl bg-[#E7F0FF] p-3 text-xs text-[#0B3D91]">
        <p className="flex items-center gap-1.5 font-semibold">{p.platform && <PlatformLogo platform={p.platform} size={14} />}{p.campaign_name ?? "Campagne inconnue"}</p>
        <p className="mt-0.5">Publicité : {p.ad_name ?? p.ad_external_id ?? "—"}</p>
      </section>

      {calls.length > 0 && (
        <section>
          <h3 className="mb-2 font-bold">Historique des appels</h3>
          <ul className="flex flex-col gap-1.5 text-xs">
            {[...calls].reverse().map((c, i) => (
              <li key={i} className="rounded-lg bg-[#F8F9FB] px-3 py-2"><b>{OUTCOME_LABEL[c.outcome] ?? c.outcome}</b> · {c.by} · {dateTime(c.at)}{c.comment ? <span className="block text-[#5F6672]" dir="auto">{c.comment}</span> : null}</li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}

export function CallLeadsPage({ commercialView = false }: { commercialView?: boolean }) {
  const [tab, setTab] = useState<CallTab>("new");
  const [assigned, setAssigned] = useState("");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [checkedState, setCheckedState] = useState<{ key: string; ids: number[] }>({ key: "", ids: [] });
  const [bulkTo, setBulkTo] = useState("");
  const [bulkBusy, setBulkBusy] = useState(false);
  const [bulkError, setBulkError] = useState("");
  const [isWide, setIsWide] = useState(true);
  const key = JSON.stringify(["call-leads", tab, assigned, search, page]);
  const list = useLoader(key, () => listCallLeads({ tab, assigned, search, page }));

  useEffect(() => {
    const mq = window.matchMedia("(min-width: 1024px)");
    const sync = () => setIsWide(mq.matches);
    sync(); mq.addEventListener("change", sync);
    return () => mq.removeEventListener("change", sync);
  }, []);
  // Auto-refresh so new leads show up while the page stays open.
  useEffect(() => { const t = setInterval(() => list.reload(), 60000); return () => clearInterval(t); }, [list]);

  const checked = checkedState.key === key ? checkedState.ids : [];
  const setChecked = (next: number[] | ((c: number[]) => number[])) => setCheckedState({ key, ids: typeof next === "function" ? next(checked) : next });
  const data = list.data;
  const canAssign = !commercialView && (data?.can_assign ?? false);
  const items = data?.items ?? [];
  const allChecked = items.length > 0 && items.every((i) => checked.includes(i.id));

  const open = (row: CallLeadRow) => {
    setSelectedId(row.id);
    if (!isWide && data) adsModal({ title: "Lead", content: <LeadDetail id={row.id} list={data} onChanged={() => list.reload()} /> });
  };

  const bulkAssign = async () => {
    setBulkBusy(true); setBulkError("");
    try { await assignCallLeads(checked, bulkTo ? Number(bulkTo) : null); setChecked([]); list.reload(); }
    catch (e) { setBulkError(e instanceof Error ? e.message : "Assignation impossible."); }
    finally { setBulkBusy(false); }
  };

  const unassignedChip = canAssign && data?.unassigned ? (
    <button type="button" onClick={() => { setAssigned("none"); setTab("new"); setPage(1); }} className="rounded-full bg-[#FFF6DB] px-4 py-2 text-sm font-bold text-[#7A5600] shadow-sm">{data.unassigned} nouveau(x) non assigné(s)</button>
  ) : null;

  const body = (
    <>

      <nav className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1" aria-label="Statuts">
        {TABS.map((t) => (
          <button key={t.key} type="button" onClick={() => { setTab(t.key); setPage(1); }}
            className={clsx("inline-flex min-h-11 shrink-0 items-center gap-2 rounded-2xl px-4 text-sm font-semibold whitespace-nowrap transition",
              tab === t.key ? "bg-[#1A1D23] text-white shadow" : "bg-white text-[#3A404B] shadow-[0_2px_8px_rgba(16,24,40,.06)]")}>
            <span className={clsx("h-2 w-2 rounded-full", t.dot)} />{t.label}
            <span className={clsx("rounded-full px-2 text-xs", tab === t.key ? "bg-white/20" : "bg-[#F1F2F4]")}>{data?.counts[t.key] ?? "·"}</span>
          </button>
        ))}
      </nav>

      <div className="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,440px)_minmax(0,1fr)]">
        <section className="min-w-0 rounded-2xl border border-[#EDF0F4] bg-white shadow-[0_4px_18px_-6px_rgba(16,24,40,.08)]">
          <div className="flex flex-wrap gap-2 border-b border-[#EDF0F4] p-3">
            <div className="relative min-w-[150px] flex-1">
              <Search className="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#8A919C]" />
              <input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} placeholder="Téléphone" className={`${inputClass} ps-9`} />
            </div>
            {canAssign && (
              <select value={assigned} onChange={(e) => { setAssigned(e.target.value); setPage(1); }} className={`${inputClass} w-auto`}>
                <option value="">Tous les commerciaux</option>
                <option value="none">Non assignés</option>
                {data?.commercials.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
            )}
          </div>

          {canAssign && checked.length > 0 && (
            <div className="flex flex-wrap items-center gap-2 border-b border-[#EDF0F4] bg-[#FFF6DB] p-3 text-sm">
              <b>{checked.length} sélectionné(s)</b>
              <select value={bulkTo} onChange={(e) => setBulkTo(e.target.value)} className={`${inputClass} min-h-9 w-auto flex-1`}>
                <option value="">Choisir un commercial…</option>
                {data?.commercials.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
              <button type="button" disabled={bulkBusy || !bulkTo} onClick={bulkAssign} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-[#1A1D23] px-3 font-bold text-white disabled:opacity-40"><UserPlus className="h-4 w-4" />Assigner</button>
              {bulkError && <p className="w-full text-xs text-[#9B1C1C]">{bulkError}</p>}
            </div>
          )}

          <ErrorNote message={list.error} />
          {!data ? <div className="p-3"><Skeleton className="h-80" /></div> : items.length === 0 ? (
            <p className="p-6 text-center text-sm text-[#5F6672]">Aucun lead ici pour le moment.</p>
          ) : (
            <ul className="divide-y divide-[#EDF0F4]">
              {canAssign && (
                <li className="flex items-center gap-3 px-3 py-2 text-xs font-semibold text-[#5F6672]">
                  <input type="checkbox" checked={allChecked} onChange={() => setChecked(allChecked ? [] : items.map((i) => i.id))} className="h-4 w-4 accent-[#1A1D23]" aria-label="Tout sélectionner" />
                  <span className="flex-1">Téléphone</span><span>Date d’arrivée</span>
                </li>
              )}
              {items.map((row) => (
                <li key={row.id} className={clsx("flex items-center gap-3 px-3 py-3 transition", selectedId === row.id ? "bg-[#FFF6DB]" : "hover:bg-[#F8F9FB]")}>
                  {canAssign && (
                    <input type="checkbox" checked={checked.includes(row.id)} onChange={() => setChecked((c) => c.includes(row.id) ? c.filter((x) => x !== row.id) : [...c, row.id])}
                      className="h-4 w-4 accent-[#1A1D23]" aria-label={`Sélectionner ${row.phone ?? row.id}`} />
                  )}
                  <button type="button" onClick={() => open(row)} className="flex min-w-0 flex-1 items-center justify-between gap-3 text-start">
                    <span className="min-w-0">
                      <span dir="ltr" className="block font-bold tabular-nums">{prettyPhone(row.phone)}</span>
                      <span className="mt-0.5 flex min-w-0 items-center gap-1.5 text-xs text-[#3A404B]">
                        {row.platform && <span className="inline-flex shrink-0 items-center gap-1 rounded-full bg-[#F1F2F4] px-2 py-0.5 font-semibold"><PlatformLogo platform={row.platform} size={12} />{PLATFORM_NAMES[row.platform] ?? row.platform}</span>}
                        <span className="truncate" dir="auto">{row.name ?? "Sans nom"}</span>
                        <span className="shrink-0 text-[#8A919C]">·</span>
                        <span className="truncate" dir="auto">{row.city ?? "Ville —"}</span>
                      </span>
                      <span className="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-[#5F6672]">
                        {tab === "all" && <Pill tone={STATUS_TONE[row.status]}>{STATUS_LABEL[row.status] ?? row.status}</Pill>}
                        {canAssign && (row.assigned_user_name ? <span className="rounded-full bg-[#E7F0FF] px-2 py-0.5 font-semibold text-[#0753C9]">{row.assigned_user_name}</span> : <span className="rounded-full bg-[#FFF6DB] px-2 py-0.5 font-semibold text-[#7A5600]">Non assigné</span>)}
                        {row.call_attempts > 0 && <span>{row.call_attempts} appel(s)</span>}
                        {row.callback_at && <span className="font-semibold text-[#7A5600]">Rappel {dateTime(row.callback_at)}</span>}
                      </span>
                    </span>
                    <span className="shrink-0 text-end text-xs tabular-nums text-[#3A404B]">{dateTime(row.first_contact_at)}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
          {data && data.pagination.last_page > 1 && (
            <div className="flex items-center justify-between gap-2 border-t border-[#EDF0F4] p-3 text-sm">
              <button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)} className="font-semibold disabled:opacity-30">‹ Précédent</button>
              <span>{data.pagination.current_page} / {data.pagination.last_page}</span>
              <button type="button" disabled={page >= data.pagination.last_page} onClick={() => setPage(page + 1)} className="font-semibold disabled:opacity-30">Suivant ›</button>
            </div>
          )}
        </section>

        {isWide && (
          <aside className="min-w-0 self-start rounded-2xl border border-[#EDF0F4] bg-white p-4 shadow-[0_4px_18px_-6px_rgba(16,24,40,.08)] lg:sticky lg:top-4">
            {selectedId && data ? <LeadDetail key={selectedId} id={selectedId} list={data} onChanged={() => list.reload()} /> : (
              <div className="grid min-h-80 place-items-center text-center text-sm text-[#5F6672]">
                <div><PhoneCall className="mx-auto mb-2 h-8 w-8 text-[#C9CDD4]" />Cliquez sur un numéro pour voir les informations du lead.</div>
              </div>
            )}
          </aside>
        )}
      </div>
    </>
  );

  if (!commercialView) {
    return <AdsShell title="Leads pubs" subtitle="Leads des formulaires publicitaires : assignez-les aux commerciaux et suivez les appels." action={unassignedChip}>{body}</AdsShell>;
  }
  return (
    <div className="ads-light -m-4 flex min-h-full flex-col gap-4 bg-[linear-gradient(180deg,#EEF3FB_0%,#F6F7FB_40%,#F4F5F7_100%)] p-4 text-[#1A1D23] sm:-m-6 sm:p-6 md:-m-8 md:p-8">
      <header className="flex items-center gap-3">
        <span className="grid h-11 w-11 place-items-center rounded-xl bg-[#FFC629] text-[#1A1D23]"><PhoneCall className="h-5 w-5" /></span>
        <div>
          <h1 className="text-xl font-extrabold sm:text-2xl">Mes leads pubs</h1>
          <p className="text-sm text-[#5F6672]">Les leads des publicités qui vous sont assignés : appelez, puis notez le résultat.</p>
        </div>
      </header>
      {body}
    </div>
  );
}
