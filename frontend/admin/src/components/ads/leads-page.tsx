"use client";

import { useState } from "react";
import { getAgents, getOptions, getProspect, getProspectMeta, listProspects } from "@/lib/ads";
import { modal } from "@/lib/modal";
import { Skeleton } from "@/components/ui/skeleton";
import type { AgentRow, Prospect, ProspectMeta } from "@/types/ads";
import {
  AdsShell, Card, ErrorNote, FilterBar, GhostButton, Pill, PlatformLogo, SERVICE_LABELS, Sheet, SourceTag, dateTime, exportExcel, exportPdf, inputClass, minutes,
  money, num, pct, useAdsFilters, useAdsRole, useLoader, adsModal, type ExportColumn,
} from "./ads-ui";
import { AttributionBlock, QualifyForm, STATUS_TONE } from "./prospect-panel";

const PROSPECT_COLUMNS: ExportColumn<Prospect>[] = [
  { header: "Date", value: (p) => dateTime(p.first_contact_at) },
  { header: "Nom", value: (p) => p.name ?? "" },
  { header: "Téléphone", value: (p) => p.phone ?? "" },
  { header: "Canal", value: (p) => p.channel },
  { header: "Campagne", value: (p) => (p.attributed ? p.campaign_name ?? p.campaign_external_id ?? "" : "Non attribué"), width: 28 },
  { header: "Publicité", value: (p) => p.ad_name ?? p.ad_external_id ?? "", width: 28 },
  { header: "Agent", value: (p) => p.assigned_user_name ?? "" },
  { header: "Statut", value: (p) => p.status_label },
  { header: "Service", value: (p) => (p.service ? SERVICE_LABELS[p.service] : "") },
];

const AGENT_COLUMNS: ExportColumn<AgentRow>[] = [
  { header: "Agent", value: (a) => a.name, width: 24 },
  { header: "Leads reçus", value: (a) => a.assigned },
  { header: "Contactés", value: (a) => a.contacted },
  { header: "1re réponse moyenne (min)", value: (a) => a.avg_first_response_minutes ?? "" },
  { header: "Qualifiés", value: (a) => a.qualified },
  { header: "Non qualifiés", value: (a) => a.disqualified },
  { header: "RDV", value: (a) => a.appointments },
  { header: "Visites", value: (a) => a.visits },
  { header: "Contrats", value: (a) => a.converted },
  { header: "CA (DH)", value: (a) => a.revenue_cents / 100 },
];

function ProspectDetail({ id, meta, onSaved }: { id: number; meta: ProspectMeta; onSaved: () => void }) {
  const p = useLoader(`prospect:${id}`, () => getProspect(id));
  if (p.error) return <ErrorNote message={p.error} />;
  if (!p.data) return <Skeleton className="h-64" />;
  const d = p.data;
  return (
    <div className="flex flex-col gap-3 text-sm">
      <div>
        <p className="font-semibold">{d.name ?? "Sans nom"} · {d.phone ?? d.email ?? "—"}</p>
        <p className="text-xs text-[#5F6672]">Premier contact {dateTime(d.first_contact_at)} · première réponse {dateTime(d.first_response_at)} · agent {d.assigned_user_name ?? "non assigné"}</p>
      </div>
      <AttributionBlock p={d} />
      {d.touches && d.touches.length > 0 && (
        <details className="text-xs">
          <summary className="cursor-pointer font-semibold">Historique des contacts publicitaires ({d.touches.length})</summary>
          <ul className="mt-2 flex flex-col gap-1">
            {d.touches.map((t, i) => <li key={i}>{dateTime(t.occurred_at)} · {t.source} · pub {t.ad_external_id ?? "—"}{t.headline ? ` · « ${t.headline} »` : ""}</li>)}
          </ul>
        </details>
      )}
      <QualifyForm prospect={d} meta={meta} onSaved={() => { onSaved(); modal.close(); }} />
    </div>
  );
}

export function AdsLeadsPage() {
  const { canView, isAdmin } = useAdsRole();
  const state = useAdsFilters("30d");
  const [status, setStatus] = useState("");
  const [attribution, setAttribution] = useState("");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const options = useLoader("options", () => getOptions());
  const meta = useLoader("prospect-meta", () => getProspectMeta());
  const listKey = JSON.stringify([state.key, status, attribution, search, page]);
  const list = useLoader(listKey, () => listProspects({ ...state.filters, status, attribution, search, page, per_page: 25 }));
  const agents = useLoader(`agents:${state.key}`, () => (canView ? getAgents(state.filters) : Promise.resolve([] as AgentRow[])));

  const open = (p: Prospect) => meta.data && adsModal({
    title: "Fiche prospect",
    content: <ProspectDetail id={p.id} meta={meta.data} onSaved={() => list.reload()} />,
  });

  return (
    <AdsShell title="Leads & agents" subtitle="Prospects issus des publicités, qualification et performance des commerciaux.">
      <FilterBar state={state} options={options.data} show={canView ? ["account", "platform", "user", "service"] : ["platform", "service"]} />
      {meta.data && <p className="rounded-xl bg-[#E7F0FF] px-4 py-2 text-sm text-[#0B3D91]"><b>Règle d’attribution :</b> {meta.data.attribution_rule}</p>}

      <Card title={<span className="flex flex-wrap items-center gap-2">Prospects <SourceTag source="crm" /></span>}
        action={list.data && list.data.items.length > 0 && <div className="flex gap-2">
          <GhostButton onClick={() => exportExcel("prospects-khadmatona-group", "Prospects", PROSPECT_COLUMNS, list.data!.items)}>Export Excel</GhostButton>
          <GhostButton onClick={() => exportPdf("Prospects publicitaires", `${state.filters.from} → ${state.filters.to}`, PROSPECT_COLUMNS, list.data!.items)}>Export PDF</GhostButton>
        </div>}>
        <div className="mb-3 flex flex-wrap gap-2">
          <input value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} placeholder="Nom ou téléphone" className={`${inputClass} max-w-[220px]`} />
          <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} className={`${inputClass} max-w-[200px]`}>
            <option value="">Tous les statuts</option>
            {meta.data?.statuses.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
          </select>
          <select value={attribution} onChange={(e) => { setAttribution(e.target.value); setPage(1); }} className={`${inputClass} max-w-[200px]`}>
            <option value="">Attribués et non attribués</option>
            <option value="attributed">Attribués à une pub</option>
            <option value="unattributed">Non attribués</option>
          </select>
        </div>
        <ErrorNote message={list.error} />
        {!list.data ? <Skeleton className="h-64" /> : list.data.items.length === 0 ? <p className="text-sm text-[#5F6672]">Aucun prospect sur la période.</p> : (
          <>
            <Sheet minWidth={1050}>
              <thead><tr><th>Date</th><th>Prospect</th><th>Canal</th><th>Campagne / publicité</th><th>Agent</th><th>Statut</th><th>Service</th><th /></tr></thead>
              <tbody>
                {list.data.items.map((p) => (
                  <tr key={p.id}>
                    <td>{dateTime(p.first_contact_at)}</td>
                    <td><b>{p.name ?? "Sans nom"}</b><br /><span className="text-xs text-[#5F6672]">{p.phone ?? p.email}</span></td>
                    <td><span className="flex items-center gap-1.5">{p.channel === "whatsapp" || p.channel === "lead_form" ? <PlatformLogo platform={p.channel === "whatsapp" ? "whatsapp" : (p.platform ?? "facebook")} size={16} /> : null}{p.channel === "lead_form" ? "Formulaire" : p.channel === "whatsapp" ? "WhatsApp" : p.channel}</span></td>
                    <td className="max-w-[280px]">{p.attributed ? <><p className="truncate">{p.campaign_name ?? p.campaign_external_id}</p><p className="truncate text-xs text-[#5F6672]">{p.ad_name ?? p.ad_external_id}</p></> : <Pill tone="gray">Non attribué</Pill>}</td>
                    <td>{p.assigned_user_name ?? "—"}</td>
                    <td><Pill tone={STATUS_TONE[p.status]}>{p.status_label}</Pill>{p.disqualification_reason && <span className="ms-1 text-xs text-[#5F6672]">{meta.data?.reasons.find((r) => r.value === p.disqualification_reason)?.label}</span>}</td>
                    <td>{p.service ? SERVICE_LABELS[p.service] : "—"}</td>
                    <td><button type="button" onClick={() => open(p)} className="text-sm font-semibold text-[#8A6400] hover:underline">Qualifier</button></td>
                  </tr>
                ))}
              </tbody>
            </Sheet>
            {list.data.pagination.last_page > 1 && (
              <div className="mt-3 flex items-center justify-end gap-2 text-sm">
                <GhostButton disabled={page <= 1} onClick={() => setPage(page - 1)}>Précédent</GhostButton>
                <span>Page {list.data.pagination.current_page} / {list.data.pagination.last_page} · {num(list.data.pagination.total)} prospects</span>
                <GhostButton disabled={page >= list.data.pagination.last_page} onClick={() => setPage(page + 1)}>Suivant</GhostButton>
              </div>
            )}
          </>
        )}
      </Card>

      {canView && (
        <Card title="Performance des agents" action={agents.data && agents.data.length > 0 && <div className="flex gap-2">
          <GhostButton onClick={() => exportExcel("agents-khadmatona-group", "Agents", AGENT_COLUMNS, agents.data!)}>Export Excel</GhostButton>
          {isAdmin && <GhostButton onClick={() => exportPdf("Performance des agents", `${state.filters.from} → ${state.filters.to}`, AGENT_COLUMNS, agents.data!)}>Export PDF</GhostButton>}
        </div>}>
          <ErrorNote message={agents.error} />
          {!agents.data ? <Skeleton className="h-40" /> : agents.data.length === 0 ? <p className="text-sm text-[#5F6672]">Aucun prospect assigné sur la période.</p> : (
            <Sheet minWidth={1000}>
              <thead><tr><th>Agent</th><th>Leads reçus</th><th>Contactés</th><th>1re réponse moy.</th><th>Qualifiés</th><th>Non qualifiés</th><th>Taux qualif.</th><th>RDV</th><th>Visites</th><th>Contrats</th><th>Taux conv.</th><th>CA</th></tr></thead>
              <tbody>
                {agents.data.map((a) => (
                  <tr key={a.user_id}>
                    <td className="font-semibold">{a.name}</td>
                    <td className="text-end tabular-nums">{num(a.assigned)}</td>
                    <td className="text-end tabular-nums">{num(a.contacted)}</td>
                    <td className="text-end tabular-nums">{minutes(a.avg_first_response_minutes)}</td>
                    <td className="text-end tabular-nums">{num(a.qualified)}</td>
                    <td className="text-end tabular-nums">{num(a.disqualified)}</td>
                    <td className="text-end tabular-nums">{pct(a.qualification_rate)}</td>
                    <td className="text-end tabular-nums">{num(a.appointments)}</td>
                    <td className="text-end tabular-nums">{num(a.visits)}</td>
                    <td className="text-end tabular-nums">{num(a.converted)}</td>
                    <td className="text-end tabular-nums">{pct(a.conversion_rate)}</td>
                    <td className="text-end tabular-nums">{money(a.revenue_cents)}</td>
                  </tr>
                ))}
              </tbody>
            </Sheet>
          )}
        </Card>
      )}
    </AdsShell>
  );
}
