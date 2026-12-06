"use client";

import Link from "next/link";
import { useState } from "react";
import { RefreshCw } from "lucide-react";
import { getAlerts, getDashboard, getOptions, syncNow } from "@/lib/ads";
import { modal } from "@/lib/modal";
import { Skeleton } from "@/components/ui/skeleton";
import type { AlertRow, Dashboard } from "@/types/ads";
import {
  AdsShell, Card, DonutChart, ErrorNote, FilterBar, Funnel, GhostButton, Kpi, NotConnected, PLATFORM_COLORS, PLATFORM_LABELS, PrimaryButton, SourceTag,
  TrendChart, dateTime, exportExcel, exportPdf, money, num, pct, ratio, useAdsFilters, useAdsRole, useLoader,
} from "./ads-ui";

const ALERT_TONE: Record<AlertRow["level"], string> = { critical: "#B3261E", warning: "#E0A800", positive: "#2E6B3F", info: "#0866FF" };

export function AdsDashboardPage() {
  const { canManage, canView } = useAdsRole();
  const state = useAdsFilters("30d");
  const options = useLoader("options", () => getOptions());
  const data = useLoader(state.key, () => getDashboard(state.filters));
  const alerts = useLoader("alerts", () => getAlerts());
  const [syncing, setSyncing] = useState(false);
  const d = data.data;

  async function sync() {
    setSyncing(true);
    try {
      const r = await syncNow();
      modal.success(`Synchronisation terminée : ${r.campaigns} campagnes, ${r.ads} publicités, ${r.insight_rows} lignes de statistiques.`);
      data.reload();
      alerts.reload();
    } catch (e) {
      modal.error(e instanceof Error ? e.message : "Synchronisation impossible");
    } finally {
      setSyncing(false);
    }
  }

  if (!canView) return <AdsShell title="Tableau de bord publicitaire"><ErrorNote message="Accès réservé à l’administrateur, au media buyer et au manager." /></AdsShell>;

  return (
    <AdsShell title="Tableau de bord publicitaire"
      subtitle={<>Dernière synchronisation Meta : {dateTime(d?.last_synced_at)} · montants en DH</>}
      action={<div className="flex flex-wrap gap-2">
        {d && <GhostButton onClick={() => exportDashboard(d, "excel")}>Export Excel</GhostButton>}
        {d && <GhostButton onClick={() => exportDashboard(d, "pdf")}>Export PDF</GhostButton>}
        {canManage && <GhostButton onClick={sync} disabled={syncing}><RefreshCw className={syncing ? "h-4 w-4 animate-spin" : "h-4 w-4"} />Synchroniser</GhostButton>}
        {canManage && <Link href="/dashboard/ads/campaigns/new" className="inline-flex min-h-10 items-center rounded-xl bg-[#FFC629] px-4 text-sm font-semibold text-[#1A1D23]">+ Nouvelle campagne</Link>}
      </div>}>
      <FilterBar state={state} options={options.data} campaigns={d?.campaigns ?? []} creatives={[]} show={["campaign", "account", "platform", "user", "service"]} />
      <ErrorNote message={data.error} />
      {d && !d.connected && <NotConnected />}
      {!d ? <Skeleton className="h-96 w-full" /> : (
        <>
          {d.notes.map((n) => <p key={n} className="rounded-xl bg-[#E7F0FF] px-4 py-2 text-sm text-[#0B3D91]">{n}</p>)}
          <section className="flex flex-col gap-2">
            <div className="flex flex-wrap items-center gap-2"><SourceTag source="meta" /><span className="text-sm text-[#5F6672]">Chiffres déclarés par Meta (diffusion, clics, conversations)</span></div>
            <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-5">
              <Kpi source="meta" label="Budget dépensé" value={money(d.meta.spend_mad_cents)} />
              <Kpi source="meta" label="Campagnes actives" value={num(d.meta.active_campaigns)} />
              <Kpi source="meta" label="Impressions" value={num(d.meta.impressions)} />
              <Kpi source="meta" label="Portée" value={num(d.meta.reach)} hint="somme des portées journalières" />
              <Kpi source="meta" label="CPM" value={money(d.meta.cpm_cents)} />
              <Kpi source="meta" label="Clics" value={num(d.meta.clicks)} />
              <Kpi source="meta" label="CPC" value={money(d.meta.cpc_cents)} />
              <Kpi source="meta" label="CTR" value={pct(d.meta.ctr)} />
              <Kpi source="meta" label="Conversations démarrées" value={num(d.meta.conversations)} hint="selon Meta" />
              <Kpi source="meta" label="Coût par conversation" value={money(d.meta.cost_per_conversation_cents)} />
            </div>
          </section>
          <section className="flex flex-col gap-2">
            <div className="flex flex-wrap items-center gap-2"><SourceTag source="crm" /><span className="text-sm text-[#5F6672]">Prospects venus des publicités, réellement reçus, qualifiés et convertis</span></div>
            <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-5">
              <Kpi source="crm" label="Messages entrants reçus" value={num(d.crm.messages_received)} hint={`${num(d.crm.conversations_received)} conversations WhatsApp`} />
              <Kpi source="crm" label="Prospects uniques" value={num(d.crm.prospects)} hint={`+ ${num(d.crm.unattributed)} non attribués`} />
              <Kpi source="crm" label="Leads qualifiés" value={num(d.crm.qualified)} />
              <Kpi source="crm" label="Leads non qualifiés" value={num(d.crm.disqualified)} />
              <Kpi source="crm" label="En attente de qualification" value={num(d.crm.pending)} hint="sans réponse ≠ non qualifié" />
              <Kpi source="crm" label="Taux de qualification" value={pct(d.crm.qualification_rate)} />
              <Kpi source="crm" label="Coût par lead unique" value={money(d.crm.cost_per_prospect_cents)} />
              <Kpi source="crm" label="Coût par lead qualifié" value={money(d.crm.cost_per_qualified_cents)} />
              <Kpi source="crm" label="Rendez-vous programmés" value={num(d.crm.appointments)} />
              <Kpi source="crm" label="Visites réalisées" value={num(d.crm.visits)} />
              <Kpi source="crm" label="Transactions conclues" value={num(d.crm.converted)} />
              <Kpi source="crm" label="Coût d’acquisition client" value={money(d.crm.cac_cents)} />
              <Kpi source="crm" label="CA agence attribué" value={money(d.crm.revenue_cents)} />
              <Kpi source="crm" label="ROAS" value={ratio(d.crm.roas)} hint="CA attribué ÷ dépense" />
            </div>
          </section>

          <div className="grid grid-cols-1 gap-4 xl:grid-cols-3">
            <Card title="Dépense et leads qualifiés" className="xl:col-span-2"><TrendChart rows={d.timeseries} /></Card>
            <Card title="Qualification des prospects">
              <DonutChart center={num(d.crm.prospects)} caption="prospects" data={[
                { label: "Qualifiés", value: d.crm.qualified, color: "#E0A800" },
                { label: "Non qualifiés", value: d.crm.disqualified, color: "#9AA1AD" },
                { label: "En attente", value: d.crm.pending, color: "#0866FF" },
                { label: "Perdus", value: d.crm.lost, color: "#B3261E" },
              ]} />
            </Card>
          </div>
          <div className="grid grid-cols-1 gap-4 lg:grid-cols-2 xl:grid-cols-3">
            <Card title="Dépense par plateforme (Meta)">
              <DonutChart format={(v) => money(v)} center={money(d.meta.spend_mad_cents)} caption="dépensés"
                data={Object.entries(d.platforms).map(([k, v]) => ({ label: PLATFORM_LABELS[k] ?? k, value: v, color: PLATFORM_COLORS[k] ?? "#B8BDC6" }))} />
            </Card>
            <Card title="Prospects par canal (CRM)">
              <DonutChart center={num(Object.values(d.channels).reduce((a, b) => a + b, 0))} caption="contacts"
                data={Object.entries(d.channels).map(([k, v]) => ({ label: PLATFORM_LABELS[k] ?? k, value: v, color: PLATFORM_COLORS[k] ?? "#B8BDC6" }))} />
            </Card>
            <Card title="Tunnel de conversion" className="lg:col-span-2 xl:col-span-1"
              action={<span className="text-xs text-[#5F6672]">Par campagne, service ou agent : utilisez les filtres</span>}>
              <Funnel stages={d.funnel} />
            </Card>
          </div>

          <Card title="Alertes & recommandations" action={<span className="text-xs text-[#5F6672]">Aucune action automatique : chaque décision revient à l’administrateur</span>}>
            {!alerts.data ? <Skeleton className="h-24 w-full" /> : alerts.data.length === 0 ? <p className="text-sm text-[#5F6672]">Aucune alerte sur les données actuelles.</p> : (
              <ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                {alerts.data.map((a, i) => (
                  <li key={`${a.type}-${i}`} className="flex gap-3 rounded-xl border border-[#E6E8EC] p-3 dark:border-border">
                    <span className="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: ALERT_TONE[a.level] }} aria-hidden="true" />
                    <div className="min-w-0 text-sm">
                      <p className="font-semibold">{a.title}</p>
                      <p className="text-[#3A404B] dark:text-text-muted">{a.why}</p>
                      <p className="mt-1"><b>Recommandation :</b> {a.recommendation}</p>
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </Card>
          {canManage && <div className="flex justify-end"><PrimaryButton onClick={() => (window.location.href = "/dashboard/ads/campaigns")}>Gérer les campagnes</PrimaryButton></div>}
        </>
      )}
    </AdsShell>
  );
}

function exportDashboard(d: Dashboard, kind: "excel" | "pdf") {
  const rows: [string, string, string][] = [
    ["Meta", "Budget dépensé", money(d.meta.spend_mad_cents)], ["Meta", "Impressions", num(d.meta.impressions)], ["Meta", "Clics", num(d.meta.clicks)],
    ["Meta", "CTR", pct(d.meta.ctr)], ["Meta", "Conversations démarrées", num(d.meta.conversations)], ["Meta", "Coût / conversation", money(d.meta.cost_per_conversation_cents)],
    ["CRM", "Prospects uniques", num(d.crm.prospects)], ["CRM", "Leads qualifiés", num(d.crm.qualified)], ["CRM", "Leads non qualifiés", num(d.crm.disqualified)],
    ["CRM", "Taux de qualification", pct(d.crm.qualification_rate)], ["CRM", "Coût / lead qualifié", money(d.crm.cost_per_qualified_cents)],
    ["CRM", "Rendez-vous", num(d.crm.appointments)], ["CRM", "Visites", num(d.crm.visits)], ["CRM", "Transactions", num(d.crm.converted)],
    ["CRM", "CA attribué", money(d.crm.revenue_cents)], ["CRM", "ROAS", ratio(d.crm.roas)],
    ...d.campaigns.map((c): [string, string, string] => ["Campagne", c.name, `${money(c.spend_mad_cents)} · ${c.qualified} qualifiés · ROAS ${ratio(c.roas)}`]),
  ];
  const cols = [{ header: "Source", value: (r: (typeof rows)[number]) => r[0], width: 12 }, { header: "Indicateur", value: (r: (typeof rows)[number]) => r[1], width: 40 }, { header: "Valeur", value: (r: (typeof rows)[number]) => r[2], width: 40 }];
  const title = `Rapport publicitaire ${d.period.from} → ${d.period.to}`;
  if (kind === "excel") void exportExcel(`ads-${d.period.from}-${d.period.to}.xlsx`, "Rapport", cols, rows);
  else exportPdf(title, "Khadmatona Group · Ads Manager", cols, rows);
}
