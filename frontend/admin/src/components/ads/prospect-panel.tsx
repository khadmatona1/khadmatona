"use client";

import { useState } from "react";
import { getConversationProspect, getProspectMeta, qualifyProspect } from "@/lib/ads";
import type { Prospect, ProspectMeta, ProspectStatus, Qualification } from "@/types/ads";
import { ErrorNote, Pill, PlatformLogo, PrimaryButton, SERVICE_LABELS, dateTime, inputClass, useLoader } from "./ads-ui";

export const STATUS_TONE: Record<ProspectStatus, "green" | "gray" | "red" | "blue" | "yellow"> = {
  new: "blue", to_contact: "yellow", no_answer: "gray", callback: "yellow", contacted: "yellow", qualifying: "yellow", qualified: "green", disqualified: "red",
  appointment: "green", visited: "green", negotiation: "green", converted: "green", lost: "gray",
};

const TRANSACTIONS: [NonNullable<Qualification["transaction"]>, string][] = [["purchase", "Achat"], ["sale", "Vente"], ["rental", "Location"], ["management", "Gestion locative"]];

/** Where the prospect came from: never invents an attribution. */
export function AttributionBlock({ p }: { p: Prospect }) {
  if (!p.attributed) {
    return (
      <div className="rounded-xl border border-dashed border-[#C9CDD4] p-3 text-xs text-[#5F6672]">
        <Pill tone="gray">Non attribué</Pill>
        <p className="mt-1">Aucune référence publicitaire reçue (message direct, bouche-à-oreille ou source inconnue).</p>
      </div>
    );
  }
  return (
    <div className="rounded-xl bg-[#E7F0FF] p-3 text-xs text-[#0B3D91]">
      <p className="flex items-center gap-1.5 font-semibold">{p.platform && <PlatformLogo platform={p.platform} size={14} />}{p.campaign_name ?? `Campagne ${p.campaign_external_id ?? "?"}`}</p>
      <p className="mt-0.5">Publicité : {p.ad_name ?? p.ad_external_id ?? "—"}</p>
      <p className="mt-0.5 opacity-80">Source : {p.attribution_source === "ctwa" ? "Click-to-WhatsApp" : p.attribution_source === "lead_ads" ? "Formulaire Lead Ads" : p.attribution_source ?? "—"} · {dateTime(p.attributed_at)}</p>
      {p.touches && p.touches.length > 1 && <p className="mt-0.5 opacity-80">{p.touches.length} contacts publicitaires dans l’historique (crédit au dernier).</p>}
    </div>
  );
}

export function QualifyForm({ prospect, meta, onSaved, compact = false }: { prospect: Prospect; meta: ProspectMeta; onSaved: (p: Prospect) => void; compact?: boolean }) {
  const [status, setStatus] = useState<ProspectStatus>(prospect.status);
  const [reason, setReason] = useState(prospect.disqualification_reason ?? "");
  const [q, setQ] = useState<Qualification>(prospect.qualification ?? {});
  const [service, setService] = useState(prospect.service ?? "");
  const [revenue, setRevenue] = useState(prospect.revenue_cents ? String(prospect.revenue_cents / 100) : "");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [saved, setSaved] = useState(false);

  async function save() {
    if (status === "disqualified" && !reason) { setError("Choisissez un motif de non-qualification."); return; }
    setBusy(true); setError(""); setSaved(false);
    try {
      const p = await qualifyProspect(prospect.id, {
        status, disqualification_reason: status === "disqualified" ? reason : null, qualification: q, service: service || null,
        revenue: status === "converted" && revenue ? Number(revenue) : undefined,
      });
      setSaved(true);
      onSaved(p);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Enregistrement impossible");
    } finally {
      setBusy(false);
    }
  }

  const text = (key: keyof Qualification, label: string, placeholder = "") => (
    <label className="flex flex-col gap-1 text-xs font-semibold">{label}
      <input value={(q[key] as string | undefined) ?? ""} placeholder={placeholder} onChange={(e) => setQ({ ...q, [key]: e.target.value })} className={inputClass} />
    </label>
  );

  return (
    <div className="flex flex-col gap-3">
      <label className="flex flex-col gap-1 text-xs font-semibold">Statut
        <select value={status} onChange={(e) => setStatus(e.target.value as ProspectStatus)} className={inputClass}>
          {meta.statuses.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
        </select>
      </label>
      {status === "disqualified" && (
        <label className="flex flex-col gap-1 text-xs font-semibold">Motif
          <select value={reason} onChange={(e) => setReason(e.target.value)} className={inputClass}>
            <option value="">Choisir…</option>
            {meta.reasons.map((r) => <option key={r.value} value={r.value}>{r.label}</option>)}
          </select>
        </label>
      )}
      <div className={compact ? "grid gap-2" : "grid gap-2 sm:grid-cols-2"}>
        <label className="flex flex-col gap-1 text-xs font-semibold">Transaction
          <select value={q.transaction ?? ""} onChange={(e) => setQ({ ...q, transaction: (e.target.value || undefined) as Qualification["transaction"] })} className={inputClass}>
            <option value="">—</option>
            {TRANSACTIONS.map(([k, l]) => <option key={k} value={k}>{l}</option>)}
          </select>
        </label>
        <label className="flex flex-col gap-1 text-xs font-semibold">Service
          <select value={service} onChange={(e) => setService(e.target.value as typeof service)} className={inputClass}>
            <option value="">—</option>
            {Object.entries(SERVICE_LABELS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
          </select>
        </label>
        {text("request_type", "Type de demande", "Ex. appartement meublé")}
        {text("budget", "Budget", "Ex. 8 000 DH / mois")}
        {text("location", "Localisation", "Ex. Guéliz, Hivernage")}
        {text("property_type", "Type de bien", "Appartement, villa, riad…")}
        {text("timeline", "Délai", "Ex. sous 1 mois")}
        {text("availability", "Disponibilité visite", "Ex. samedi matin")}
      </div>
      {status === "converted" && (
        <label className="flex flex-col gap-1 text-xs font-semibold">Chiffre d’affaires généré (DH)
          <input type="number" min={0} value={revenue} onChange={(e) => setRevenue(e.target.value)} className={inputClass} />
        </label>
      )}
      <label className="flex flex-col gap-1 text-xs font-semibold">Commentaire
        <textarea rows={2} value={q.comment ?? ""} onChange={(e) => setQ({ ...q, comment: e.target.value })} className={`${inputClass} py-2`} />
      </label>
      <ErrorNote message={error} />
      <div className="flex items-center justify-end gap-3">
        {saved && <span className="text-xs text-[#2E6B3F]">Enregistré</span>}
        <PrimaryButton disabled={busy} onClick={save}>{busy ? "Enregistrement…" : "Enregistrer"}</PrimaryButton>
      </div>
      <p className="text-[0.7rem] text-[#5F6672]">Sans réponse du client, laissez « À contacter » ou « Contacté » : il reste en attente et n’est pas compté comme non qualifié.</p>
    </div>
  );
}

/** Qualification panel embedded in a WhatsApp conversation (Messagerie). */
export function ConversationProspectPanel({ conversationId }: { conversationId: number }) {
  const prospect = useLoader(`conv-prospect:${conversationId}`, () => getConversationProspect(conversationId).catch(() => null));
  const meta = useLoader("prospect-meta", () => getProspectMeta().catch(() => null));
  const [open, setOpen] = useState(false);
  const p = prospect.data;
  if (!p || !meta.data) return null;
  return (
    <div className="border-b border-border bg-[#FFFBEA] px-4 py-2 text-sm text-[#1A1D23]">
      <button type="button" onClick={() => setOpen(!open)} className="flex w-full flex-wrap items-center gap-2 text-left">
        <span className="font-semibold">Qualification</span>
        <Pill tone={STATUS_TONE[p.status]}>{p.status_label}</Pill>
        {p.attributed ? <span className="truncate text-xs text-[#0753C9]">Pub : {p.campaign_name ?? p.ad_name ?? "Meta"}</span> : <span className="text-xs text-[#5F6672]">Non attribué</span>}
        <span className="ms-auto text-xs text-[#5F6672]">{open ? "Fermer" : "Ouvrir"}</span>
      </button>
      {open && (
        <div className="mt-3 flex flex-col gap-3 pb-2">
          <AttributionBlock p={p} />
          <QualifyForm key={p.id} prospect={p} meta={meta.data} compact onSaved={() => prospect.reload()} />
        </div>
      )}
    </div>
  );
}
