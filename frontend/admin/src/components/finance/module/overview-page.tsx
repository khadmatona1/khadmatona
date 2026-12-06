"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { Plus } from "lucide-react";
import { getOverview } from "@/lib/finance-module";
import { modal } from "@/lib/modal";
import { Skeleton } from "@/components/ui/skeleton";
import { CollaboratorCard, CollaboratorDetail } from "./collaborator-card";
import { ExpenseForm } from "./expense-form";
import { Donut, FinanceShell, HBars, Kpi, MonthBars, Panel, PeriodBar, dh, percent, useFinanceRole, useLoader, usePeriod } from "./finance-ui";

export function FinanceOverviewPage() {
  const router = useRouter();
  const { canManage, user } = useFinanceRole();
  const periodState = usePeriod("month");
  const { period } = periodState;
  const [selected, setSelected] = useState<number | null>(null);
  const overview = useLoader(`${period.from}|${period.to}|${canManage}`, () => (canManage ? getOverview(period) : Promise.resolve(null)));

  useEffect(() => {
    if (user && !canManage) router.replace("/dashboard/finance/depenses");
  }, [user, canManage, router]);

  const data = overview.data;
  const k = data?.kpis;
  const selectedRow = data?.collaborators.find((c) => c.id === selected) ?? null;
  const openNew = () => modal.custom({ title: "Nouvelle dépense", content: <ExpenseForm onSaved={overview.reload} /> });

  return (
    <FinanceShell title="Finance & Gestion des dépenses" subtitle="Dépenses, avances, remboursements, charges et rentabilité des appartements"
      action={<div className="flex flex-wrap items-center gap-2"><PeriodBar state={periodState} />
        <button type="button" onClick={openNew} className="inline-flex min-h-11 items-center gap-2 rounded-full bg-gradient-gold px-5 text-sm font-bold text-ink shadow-sm hover:brightness-110"><Plus className="h-4 w-4" />Nouvelle dépense</button></div>}>
      {overview.error && <p className="rounded-lg bg-error-surface p-3 text-sm text-error">{overview.error}</p>}
      {!data || !k ? <Skeleton className="h-72 w-full" /> : (
        <>
          {(k.pending_expenses > 0 || k.pending_advances > 0) && (
            <Link href="/dashboard/finance/depenses?status=pending" className="flex flex-wrap items-center gap-2 rounded-xl border border-amber-500/40 bg-amber-400/15 px-4 py-3 text-sm font-semibold text-amber-800 dark:text-amber-300">
              {k.pending_expenses} dépense(s) et {k.pending_advances} opération(s) d’avance en attente de validation →
            </Link>
          )}
          <section aria-label="Indicateurs" className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
            <Kpi delay={0} label="Total des avances distribuées" value={dh(k.advances_distributed)} hint="remises par la caisse agence" />
            <Kpi delay={50} label="Total des dépenses" value={dh(k.expenses_total)} hint="toutes sources confondues" />
            <Kpi delay={100} label="Solde disponible chez les collaborateurs" value={dh(k.collaborators_available)} tone="green" hint="avances non consommées" />
            <Kpi delay={150} label="Dépenses générales (agence)" value={dh(k.general_expenses)} />
            <Kpi delay={200} label="Dépenses liées aux appartements" value={dh(k.property_expenses)} />
            <Kpi delay={250} label="À refacturer aux propriétaires" value={dh(k.rebill_owner)} tone={k.rebill_owner > 0 ? "amber" : "gray"} />
            <Kpi delay={300} label="À refacturer aux locataires" value={dh(k.rebill_tenant)} tone={k.rebill_tenant > 0 ? "amber" : "gray"} />
            <Kpi delay={350} label="Remboursements dus aux collaborateurs" value={dh(k.reimbursements_due)} tone={k.reimbursements_due > 0 ? "red" : "green"} hint="fonds personnels + dépassements" />
            <Kpi delay={400} label="Bénéfice global des appartements" value={dh(k.apartments_profit)} dark hint={`avant impôts · marge ${percent(k.apartments_margin)}`} />
          </section>

          <Panel title="Avances et dépenses par collaborateur" action={<span className="text-sm text-text-muted">Cliquez une carte pour voir ses transactions</span>}>
            {!data.collaborators.length ? <p className="text-sm text-text-muted">Aucun collaborateur.</p> : (
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                {data.collaborators.map((row, i) => <CollaboratorCard key={row.id} row={row} delay={i * 60} selected={row.id === selected} onSelect={() => setSelected(row.id === selected ? null : row.id)} />)}
              </div>
            )}
            {selectedRow && <div className="mt-4"><CollaboratorDetail id={selectedRow.id} name={selectedRow.name} period={period} /></div>}
          </Panel>

          <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
            <Panel title="Dépenses par catégorie"><Donut data={data.charts.by_category} centerLabel={dh(k.expenses_total)} centerCaption="total" /></Panel>
            <Panel title="Dépenses générales vs immobilières">
              <Donut data={[{ label: "Liées aux appartements", value: k.property_expenses, color: "#c9952f" }, { label: "Générales (agence)", value: k.general_expenses, color: "#3b82f6" }]}
                centerLabel={k.expenses_total ? `${Math.round((k.property_expenses / k.expenses_total) * 100)} %` : "—"} centerCaption="immobilier" />
            </Panel>
            <Panel title="Dépenses par collaborateur"><Donut data={data.charts.by_collaborator} centerLabel={dh(k.expenses_total)} centerCaption="total" /></Panel>
            <Panel title="Avances consommées et disponibles">
              <Donut data={[{ label: "Consommées", value: data.charts.advances.consumed, color: "#c9952f" }, { label: "Disponibles", value: data.charts.advances.available, color: "#10b981" }]}
                centerLabel={dh(data.charts.advances.consumed + data.charts.advances.available)} centerCaption="avances" />
            </Panel>
            <Panel title="Dépenses par appartement (top 10)"><HBars data={data.charts.by_property} /></Panel>
            <Panel title="Évolution mensuelle des dépenses">
              <MonthBars data={data.charts.trend} series={[{ key: "property", label: "Appartements", color: "#c9952f" }, { key: "general", label: "Agence", color: "#3b82f6" }]} />
            </Panel>
            <Panel title="Évolution mensuelle des bénéfices (appartements)" className="xl:col-span-2">
              <MonthBars data={data.charts.trend.map((t) => ({ month: t.month, profit: t.profit }))} series={[{ key: "profit", label: "Bénéfice agence", color: "#10b981" }]} />
            </Panel>
          </div>
        </>
      )}
    </FinanceShell>
  );
}
