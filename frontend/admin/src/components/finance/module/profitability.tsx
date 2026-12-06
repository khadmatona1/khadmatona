"use client";

import Link from "next/link";
import { useMemo, useState } from "react";
import clsx from "clsx";
import { Download, FileText, Plus } from "lucide-react";
import { getProfitability, getPropertyProfit } from "@/lib/finance-module";
import { modal } from "@/lib/modal";
import type { ChargeBuckets, PropertyProfit } from "@/types/finance-module";
import { ExpenseForm } from "./expense-form";
import { Donut, FinanceShell, Kpi, LABELS, MonthBars, Panel, PeriodBar, Pill, TONE_TEXT, dh, exportExcel, exportPdf, marginTone, percent, signTone, useLoader, usePeriod, type ExportColumn } from "./finance-ui";

const BUCKET_LABELS: Record<keyof ChargeBuckets, string> = {
  owner_rent: "Loyer du propriétaire", platform_fees: "Charges Airbnb / Booking", utilities: "Eau et électricité", internet: "Internet",
  cleaning: "Ménage", accessories: "Accessoires", maintenance: "Maintenance", repairs: "Réparations", other: "Autres charges",
};
const BUCKET_COLORS: Record<keyof ChargeBuckets, string> = {
  owner_rent: "#334155", platform_fees: "#ec4899", utilities: "#3b82f6", internet: "#14b8a6", cleaning: "#8b5cf6",
  accessories: "#f59e0b", maintenance: "#64748b", repairs: "#ef4444", other: "#84cc16",
};

function Line({ label, value, tone, strong, sub }: { label: string; value: string; tone?: string; strong?: boolean; sub?: boolean }) {
  return (
    <div className={clsx("flex justify-between gap-3 py-2 text-sm", strong ? "mt-1 border-t-2 border-text pt-3 text-base font-bold" : "border-b border-border", sub && "ps-4 text-text-muted")}>
      <span>{label}</span><span className={clsx("font-mono tabular-nums", strong ? "" : "font-semibold", tone)}>{value}</span>
    </div>
  );
}

/** Breakdown + donut for one property: used by the property's "Finance & Rentabilité" tab. */
export function PropertyFinancePanel({ propertyId }: { propertyId: number }) {
  const periodState = usePeriod("month");
  const { period } = periodState;
  const report = useLoader(`${propertyId}|${period.from}|${period.to}`, () => getPropertyProfit(propertyId, period));
  const row = report.data?.property;
  const addExpense = () => modal.custom({ title: "Nouvelle dépense", content: <ExpenseForm defaultPropertyId={propertyId} onSaved={report.reload} /> });

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <PeriodBar state={periodState} />
        <button type="button" onClick={addExpense} className="inline-flex min-h-11 items-center gap-2 rounded-full bg-gradient-gold px-5 text-sm font-bold text-ink"><Plus className="h-4 w-4" />Dépense sur ce bien</button>
      </div>
      {report.error && <p className="rounded-lg bg-error-surface p-3 text-sm text-error">{report.error}</p>}
      {report.loading && !report.data ? <p className="text-sm text-text-muted">Chargement…</p> : !row ? (
        <p className="rounded-xl border border-dashed border-border-strong p-6 text-sm text-text-muted">Ce bien n’a pas de contrat de gestion / location dans le module Location. Ajoutez-le dans <Link href="/dashboard/rental/properties" className="text-gold-primary underline">Location › Biens gérés</Link> pour suivre sa rentabilité.</p>
      ) : <PropertyBreakdown row={row} monthly={report.data?.monthly ?? []} />}
    </div>
  );
}

function PropertyBreakdown({ row, monthly }: { row: PropertyProfit; monthly: { month: string; revenue: number; charges: number; profit: number }[] }) {
  const caseA = row.case === "A";
  const buckets = Object.keys(BUCKET_LABELS) as (keyof ChargeBuckets)[];
  const donut = caseA
    ? [...buckets.map((b) => ({ label: BUCKET_LABELS[b], value: row.agency_charges[b], color: BUCKET_COLORS[b] })), { label: "Bénéfice", value: Math.max(0, row.profit), color: "#10b981" }]
    : [{ label: "Part propriétaire (net)", value: Math.max(0, row.owner_due), color: "#334155" }, { label: "Charges propriétaire", value: row.owner_charges_total, color: "#3b82f6" },
      { label: "Frais plateformes", value: row.platform_fees, color: "#ec4899" }, { label: "Charges agence", value: row.agency_charges_total, color: "#f59e0b" }, { label: "Bénéfice agence", value: Math.max(0, row.profit), color: "#10b981" }];

  return (
    <>
      <div className="flex flex-wrap items-center gap-2 text-sm">
        <span className="rounded-full bg-ink px-3 py-1 text-xs font-bold text-gold-secondary">{LABELS.contract[row.contract_type]}</span>
        <span className="text-text-muted">{caseA ? `Loyer propriétaire ${dh(row.monthly_owner_rent)} / mois · revenus 100 % agence` : `Commission ${row.commission_rate} % (contrat du bien) · revenus appartenant au propriétaire`}</span>
      </div>
      <section className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <Kpi label="Revenus générés" value={dh(row.revenue)} hint={`${row.reservations} réservation(s) · ${row.nights} nuit(s)`} />
        <Kpi label="Revenus encaissés" value={dh(row.collected)} tone="green" hint={`Reste à encaisser ${dh(row.outstanding)}`} />
        <Kpi label={caseA ? "Charges agence" : "Revenu agence (commission)"} value={dh(caseA ? row.agency_charges_total : row.agency_revenue)} tone={caseA ? "red" : "gold"} />
        <Kpi label="Bénéfice net avant impôts" value={dh(row.profit)} dark hint={`Marge ${percent(row.margin, 2)}`} />
      </section>
      <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <Panel title="Détail">
          <Line label={caseA ? "Revenus générés" : "Revenus des réservations (propriétaire)"} value={dh(row.revenue)} />
          <Line label="Revenus encaissés" value={dh(row.collected)} sub />
          <Line label="Montants restant à encaisser" value={dh(row.outstanding)} tone={row.outstanding > 0 ? TONE_TEXT.amber : undefined} sub />
          {caseA ? <Line label="Loyer du propriétaire" value={`− ${dh(row.agency_charges.owner_rent)}`} /> : <Line label={`Commission de gestion (${row.commission_rate} %)`} value={dh(row.commission)} tone={TONE_TEXT.gold} />}
          <Line label="Charges Airbnb / Booking" value={caseA ? `− ${dh(row.platform_fees)}` : `${dh(row.platform_fees)} (déduites avant commission)`} />
          {buckets.filter((b) => b !== "owner_rent" && b !== "platform_fees").map((b) => (
            <Line key={b} label={BUCKET_LABELS[b] + (caseA ? "" : " (agence)")} value={row.agency_charges[b] ? `− ${dh(row.agency_charges[b])}` : dh(0)} />
          ))}
          {!caseA && <Line label="Charges supportées par le propriétaire" value={dh(row.owner_charges_total)} sub />}
          {row.tenant_rebill > 0 && <Line label="À refacturer au locataire" value={dh(row.tenant_rebill)} tone={TONE_TEXT.amber} sub />}
          <Line label={caseA ? "Bénéfice net avant impôts" : "Bénéfice agence avant impôts"} value={dh(row.profit)} tone={TONE_TEXT[signTone(row.profit)]} strong />
          <Line label={caseA ? "Marge de rentabilité" : "Marge sur le revenu agence"} value={percent(row.margin, 2)} tone={TONE_TEXT[marginTone(row.margin)]} sub />
          <Line label="Montant à reverser au propriétaire" value={dh(row.owner_due)} sub />
          <p className="mt-3 text-xs leading-relaxed text-text-muted">{caseA
            ? "Location / sous-location : tous les revenus sont du chiffre d’affaires agence ; le loyer versé au propriétaire est une charge."
            : "Gestion locative : les revenus des réservations ne sont pas du chiffre d’affaires agence. Seule la commission l’est. Les charges du propriétaire vont dans son relevé."}</p>
        </Panel>
        <div className="flex flex-col gap-4">
          <Panel title={caseA ? "Répartition revenus / charges / bénéfice" : "Répartition des revenus"}>
            <Donut data={donut} centerLabel={dh(row.revenue)} centerCaption="revenus" />
          </Panel>
          <Panel title="Bénéfice mensuel (12 mois)">
            <MonthBars data={monthly} series={[{ key: "profit", label: "Bénéfice", color: "#10b981" }]} />
          </Panel>
        </div>
      </div>
    </>
  );
}

const COMPARE_COLUMNS: ExportColumn<PropertyProfit>[] = [
  { header: "Appartement", value: (r) => r.title, width: 30 },
  { header: "Type de contrat", value: (r) => LABELS.contract[r.contract_type], width: 18 },
  { header: "Revenus (MAD)", value: (r) => r.revenue / 100 },
  { header: "Charges agence (MAD)", value: (r) => r.agency_charges_total / 100 },
  { header: "Commission (MAD)", value: (r) => r.commission / 100 },
  { header: "Bénéfice agence (MAD)", value: (r) => r.profit / 100 },
  { header: "Marge (%)", value: (r) => r.margin ?? "" },
  { header: "À reverser propriétaire (MAD)", value: (r) => r.owner_due / 100, width: 24 },
];

export function ProfitabilityPage() {
  const periodState = usePeriod("month");
  const { period } = periodState;
  const [sort, setSort] = useState<"margin" | "profit" | "revenue">("profit");
  const report = useLoader(`${period.from}|${period.to}`, () => getProfitability(period));
  const rows = useMemo(() => [...(report.data?.properties ?? [])].sort((a, b) => (sort === "margin" ? (b.margin ?? -1e9) - (a.margin ?? -1e9) : b[sort] - a[sort])), [report.data, sort]);
  const totals = report.data?.totals;
  const subtitle = `Période du ${period.from} au ${period.to}`;

  return (
    <FinanceShell title="Rentabilité par appartement" subtitle="Comparatif des biens gérés : revenus, charges, commission, bénéfice et marge" action={<PeriodBar state={periodState} />}>
      {totals && (
        <section className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-5">
          <Kpi label="Revenus des réservations" value={dh(totals.revenue)} />
          <Kpi label="Chiffre d’affaires agence" value={dh(totals.agency_revenue)} tone="gold" hint="location + commissions" />
          <Kpi label="Charges agence" value={dh(totals.agency_charges_total)} tone="red" />
          <Kpi label="À reverser aux propriétaires" value={dh(totals.owner_due)} tone="blue" />
          <Kpi label="Bénéfice agence" value={dh(totals.profit)} dark hint={`Marge ${percent(totals.margin)}`} />
        </section>
      )}
      <Panel title="Comparatif des appartements" action={
        <div className="flex flex-wrap items-center gap-2">
          <span className="text-sm text-text-muted">Classer par</span>
          {([["profit", "Bénéfice"], ["margin", "Marge"], ["revenue", "Revenus"]] as const).map(([key, label]) => (
            <button key={key} type="button" onClick={() => setSort(key)} aria-pressed={sort === key} className={clsx("min-h-9 rounded-full border px-3.5 text-sm font-semibold", sort === key ? "border-ink bg-ink text-gold-secondary" : "border-border text-text-muted")}>{label}</button>
          ))}
          <button type="button" onClick={() => exportExcel(`rentabilite_${period.from}_${period.to}.xlsx`, "Rentabilité", COMPARE_COLUMNS, rows)} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border-strong px-3 text-sm font-semibold"><Download className="h-4 w-4" />Excel</button>
          <button type="button" onClick={() => exportPdf("Rentabilité par appartement", subtitle, COMPARE_COLUMNS, rows, totals ? [["Bénéfice agence", dh(totals.profit)], ["Marge", percent(totals.margin)]] : [])} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border-strong px-3 text-sm font-semibold"><FileText className="h-4 w-4" />PDF</button>
        </div>}>
        <div className="overflow-x-auto rounded-xl border border-border">
          <table className="w-full min-w-[1040px] text-[0.84rem]">
            <thead><tr className="bg-ink text-white"><th className="px-3 py-3 text-start">#</th><th className="px-3 py-3 text-start">Appartement</th><th className="px-3 py-3 text-start">Contrat</th><th className="px-3 py-3 text-end">Revenus</th><th className="px-3 py-3 text-end">Charges</th><th className="px-3 py-3 text-end">Commission</th><th className="px-3 py-3 text-end">Bénéfice agence</th><th className="px-3 py-3 text-start">Marge</th><th className="px-3 py-3 text-end">À reverser</th></tr></thead>
            <tbody>
              {!rows.length ? <tr><td colSpan={9} className="px-4 py-10 text-center text-text-muted">{report.loading ? "Chargement…" : "Aucun bien géré."}</td></tr> : rows.map((r, i) => (
                <tr key={r.property_id} className="border-t border-border hover:bg-gold-primary/5">
                  <td className="px-3 py-2 font-mono text-text-muted">{i + 1}</td>
                  <td className="px-3 py-2">
                    <Link href={`/dashboard/properties/${r.property_id}?tab=finance`} className="flex items-center gap-3 hover:text-gold-primary">
                      {/* eslint-disable-next-line @next/next/no-img-element -- remote media URL, thumbnail only */}
                      {r.cover_image ? <img src={r.cover_image} alt="" className="h-10 w-14 shrink-0 rounded-md object-cover" /> : <span className="h-10 w-14 shrink-0 rounded-md bg-surface-sunken" />}
                      <span className="flex min-w-0 flex-col"><span className="truncate font-semibold">{r.title}</span><span className="text-xs text-text-muted">{r.owner_name ?? "Propriétaire non renseigné"}</span></span>
                    </Link>
                  </td>
                  <td className="px-3 py-2"><Pill tone={r.case === "A" ? "purple" : "blue"}>{LABELS.contract[r.contract_type]}</Pill></td>
                  <td className="px-3 py-2 text-end font-mono tabular-nums">{dh(r.revenue)}</td>
                  <td className="px-3 py-2 text-end font-mono tabular-nums text-red-600 dark:text-red-400">{dh(r.agency_charges_total)}</td>
                  <td className="px-3 py-2 text-end font-mono tabular-nums">{r.commission ? dh(r.commission) : "—"}</td>
                  <td className={clsx("px-3 py-2 text-end font-mono font-bold tabular-nums", TONE_TEXT[signTone(r.profit)])}>{dh(r.profit)}</td>
                  <td className="px-3 py-2"><div className="flex items-center gap-2"><div className="h-2 w-20 overflow-hidden rounded-full bg-surface-sunken"><div className="h-full rounded-full" style={{ width: `${Math.max(0, Math.min(100, r.margin ?? 0))}%`, backgroundColor: { green: "#10b981", amber: "#f59e0b", red: "#ef4444", gray: "#94a3b8" }[marginTone(r.margin) as "green" | "amber" | "red" | "gray"] }} /></div><Pill tone={marginTone(r.margin)}>{percent(r.margin)}</Pill></div></td>
                  <td className="px-3 py-2 text-end font-mono tabular-nums">{r.owner_due ? dh(r.owner_due) : "—"}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Panel>
      <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <Panel title="Bénéfice agence par appartement">
          <Donut data={rows.filter((r) => r.profit > 0).map((r) => ({ label: r.title, value: r.profit }))} centerLabel={dh(totals?.profit ?? 0)} centerCaption="bénéfice" />
        </Panel>
        <Panel title="Comparaison mensuelle (tous biens, 12 mois)">
          <MonthBars data={report.data?.monthly ?? []} series={[{ key: "profit", label: "Bénéfice agence", color: "#10b981" }]} />
        </Panel>
      </div>
    </FinanceShell>
  );
}
