"use client";

import Link from "next/link";
import { useState } from "react";
import { Bell, ChartPie, ChartSpline, CircleAlert, Coins, Database, Download, Eye, FileText, Funnel as FunnelIcon, Layers, Megaphone, MessageCircleMore, MousePointer2, Percent, Plus, ReceiptText, RefreshCw, Settings, UsersRound } from "lucide-react";
import { getAlerts, getDashboard, getOptions, syncNow } from "@/lib/ads";
import { modal } from "@/lib/modal";
import { Skeleton } from "@/components/ui/skeleton";
import type { AlertRow, Dashboard } from "@/types/ads";
import {
  AdsShell, Card, DonutChart, ErrorNote, FilterBar, Funnel, GhostButton, Kpi, NotConnected, PLATFORM_COLORS, PLATFORM_LABELS, PrimaryButton,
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
      action={<div className="flex flex-wrap items-center gap-2">
        {d && <GhostButton onClick={() => exportDashboard(d, "excel")}><Download className="h-4 w-4" />Export Excel</GhostButton>}
        {d && <GhostButton onClick={() => exportDashboard(d, "pdf")}><FileText className="h-4 w-4" />Export PDF</GhostButton>}
        {canManage && <GhostButton onClick={sync} disabled={syncing}><RefreshCw className={syncing ? "h-4 w-4 animate-spin" : "h-4 w-4"} />Synchroniser</GhostButton>}
        {canManage && <Link href="/dashboard/ads/campaigns/new" className="inline-flex min-h-10 items-center gap-1.5 rounded-full bg-[#FFC629] px-5 text-sm font-bold text-[#1A1D23] shadow-[0_8px_20px_-10px_rgba(224,168,0,.9)] hover:brightness-95"><Plus className="h-4 w-4" />Nouvelle campagne</Link>}
      </div>}>
      <FilterBar state={state} options={options.data} campaigns={d?.campaigns ?? []} creatives={[]} show={["campaign", "account", "platform", "user", "service"]} />
      <ErrorNote message={data.error} />
      {d && !d.connected && <NotConnected />}
      {!d ? <Skeleton className="h-96 w-full" /> : (
        <>
          {d.notes.map((n) => <p key={n} className="rounded-xl bg-[#E7F0FF] px-4 py-2 text-sm text-[#0B3D91]">{n}</p>)}
          <section aria-label="Chiffres Meta" className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 md:grid-cols-3 xl:grid-cols-5">
            <Kpi source="meta" icon={Database} tone="#8B5CF6" label="Budget dépensé" value={money(d.meta.spend_mad_cents)} />
            <Kpi source="meta" icon={Megaphone} tone="#0EA5E9" label="Campagnes actives" value={num(d.meta.active_campaigns)} />
            <Kpi source="meta" icon={Eye} tone="#14B8A6" label="Impressions" value={num(d.meta.impressions)} />
            <Kpi source="meta" icon={UsersRound} tone="#F59E0B" label="Portée" value={num(d.meta.reach)} hint="Somme des portées journalières" />
            <Kpi source="meta" icon={Layers} tone="#7C3AED" label="CPM" value={money(d.meta.cpm_cents)} />
            <Kpi source="meta" icon={MousePointer2} tone="#0866FF" label="Clics" value={num(d.meta.clicks)} />
            <Kpi source="meta" icon={Coins} tone="#F97316" label="CPC" value={money(d.meta.cpc_cents)} />
            <Kpi source="meta" icon={Percent} tone="#EC4899" label="CTR" value={pct(d.meta.ctr)} />
            <Kpi source="meta" icon={MessageCircleMore} tone="#22C55E" label="Conversations démarrées" value={num(d.meta.conversations)} hint="selon Meta" />
            <Kpi source="meta" icon={ReceiptText} tone="#6D28D9" label="Coût par conversation" value={money(d.meta.cost_per_conversation_cents)} />
          </section>

          <div className="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-[1.5fr_1.15fr_1fr_1fr]">
            <Card title="Dépense et leads qualifiés" icon={ChartSpline} className="md:col-span-2 2xl:col-span-1"><TrendChart rows={d.timeseries} /></Card>
            <Card title="Dépense par plateforme (Meta)" icon={Layers}>
              <DonutChart format={(v) => money(v)} center={money(d.meta.spend_mad_cents)} caption="dépensés"
                data={Object.entries(d.platforms).map(([k, v]) => ({ label: PLATFORM_LABELS[k] ?? k, value: v, color: PLATFORM_COLORS[k] ?? "#B8BDC6" }))} />
            </Card>
            <Card title="Prospects par canal (CRM)" icon={UsersRound}>
              <DonutChart center={num(Object.values(d.channels).reduce((a, b) => a + b, 0))} caption="contacts"
                data={Object.entries(d.channels).map(([k, v]) => ({ label: PLATFORM_LABELS[k] ?? k, value: v, color: PLATFORM_COLORS[k] ?? "#B8BDC6" }))} />
            </Card>
            <Card title="Tunnel de conversion" icon={FunnelIcon}>
              <Funnel stages={d.funnel} compact />
            </Card>
          </div>

          <Card title="Résultats CRM" icon={ChartPie} action={<span className="text-xs text-[#5F6672]">Prospects venus des publicités, réellement reçus, qualifiés et convertis</span>}>
            <div className="grid grid-cols-2 gap-x-6 gap-y-3 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-7">
              {([
                ["Messages entrants", num(d.crm.messages_received)], ["Prospects uniques", num(d.crm.prospects)], ["Leads qualifiés", num(d.crm.qualified)],
                ["Non qualifiés", num(d.crm.disqualified)], ["En attente", num(d.crm.pending)], ["Taux de qualification", pct(d.crm.qualification_rate)],
                ["Coût / lead unique", money(d.crm.cost_per_prospect_cents)], ["Coût / lead qualifié", money(d.crm.cost_per_qualified_cents)],
                ["Rendez-vous", num(d.crm.appointments)], ["Visites", num(d.crm.visits)], ["Transactions", num(d.crm.converted)],
                ["Coût d’acquisition", money(d.crm.cac_cents)], ["CA attribué", money(d.crm.revenue_cents)], ["ROAS", ratio(d.crm.roas)],
              ] as [string, string][]).map(([label, value]) => (
                <div key={label} className="flex flex-col border-s-2 border-[#FFC629] ps-3">
                  <span className="text-[0.75rem] text-[#5F6672]">{label}</span>
                  <span className="text-lg font-extrabold tabular-nums">{value}</span>
                </div>
              ))}
            </div>
            <p className="mt-3 text-[0.72rem] text-[#5F6672]">+ {num(d.crm.unattributed)} prospects non attribués · {num(d.crm.conversations_received)} conversations WhatsApp · sans réponse ≠ non qualifié</p>
          </Card>

          <Card title="Alertes & recommandations" icon={Bell} action={<span className="text-xs text-[#5F6672]">Aucune action automatique : chaque décision revient à <b className="text-[#1A1D23]">l’administrateur</b></span>}>
            <div className="flex flex-col gap-3 xl:flex-row xl:items-center">
              {!alerts.data ? <Skeleton className="h-24 w-full" /> : alerts.data.length === 0 ? <p className="flex-1 text-sm text-[#5F6672]">Aucune alerte sur les données actuelles.</p> : (
                <ul className="grid flex-1 grid-cols-1 gap-3 lg:grid-cols-2">
                  {alerts.data.map((a, i) => (
                    <li key={`${a.type}-${i}`} className="flex gap-3 rounded-2xl border border-[#EDF0F4] bg-white p-4 shadow-[0_2px_10px_rgba(16,24,40,.05)]">
                      <CircleAlert className="mt-0.5 h-5 w-5 shrink-0" style={{ color: ALERT_TONE[a.level] }} aria-hidden="true" />
                      <div className="min-w-0 text-sm">
                        <p className="font-bold">{a.title}</p>
                        <p className="text-[#3A404B]">{a.why}</p>
                        <p className="mt-2 rounded-lg bg-[#FFF6D6] px-3 py-1.5 text-[0.82rem]"><b>Recommandation :</b> {a.recommendation}</p>
                      </div>
                    </li>
                  ))}
                </ul>
              )}
              {canManage && <PrimaryButton className="shrink-0 self-end xl:self-center" onClick={() => (window.location.href = "/dashboard/ads/campaigns")}><Settings className="h-4 w-4" />Gérer les campagnes</PrimaryButton>}
            </div>
          </Card>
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
