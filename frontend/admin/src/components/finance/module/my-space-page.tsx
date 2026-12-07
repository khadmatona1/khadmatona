"use client";

import Link from "next/link";
import { Plus } from "lucide-react";
import { getCollaborators } from "@/lib/finance-module";
import { modal } from "@/lib/modal";
import { Skeleton } from "@/components/ui/skeleton";
import { CollaboratorCard, CollaboratorDetail } from "./collaborator-card";
import { ExpenseForm } from "./expense-form";
import { FinanceShell, Kpi, Panel, PeriodBar, dh, useFinanceRole, useLoader, usePeriod } from "./finance-ui";

/** A collaborator's own finance dashboard: balance, advances, expenses and history - never agency-wide figures. */
export function MySpacePage() {
  const period = usePeriod("month");
  const { user } = useFinanceRole();
  const { data, error, loading, reload } = useLoader(`me|${period.period.from}|${period.period.to}`, () => getCollaborators(period.period));
  const me = data?.find((row) => row.id === user?.id) ?? null;

  const openExpense = () => modal.custom({ title: "Nouvelle dépense", content: <ExpenseForm onSaved={reload} /> });

  return (
    <FinanceShell title="Mon espace finance" subtitle="Votre solde, vos avances, vos dépenses et vos remboursements"
      action={<div className="flex flex-wrap items-center gap-2"><PeriodBar state={period} /><button type="button" onClick={openExpense} className="inline-flex items-center gap-2 rounded-full bg-gradient-gold px-5 py-2.5 text-sm font-semibold text-ink shadow-gold"><Plus className="h-4 w-4" />Nouvelle dépense</button></div>}>
      {error ? <p className="rounded-xl border border-error/30 bg-error/10 p-4 text-sm text-error">{error}</p> : loading && !data ? (
        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">{[0, 1, 2, 3].map((i) => <Skeleton key={i} className="h-24 rounded-2xl" />)}</div>
      ) : !me ? (
        <Panel><p className="text-sm text-text-muted">Aucune donnée financière pour votre compte sur cette période.</p></Panel>
      ) : (
        <>
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Kpi label="Avances reçues" value={dh(me.advances_received)} tone="blue" delay={0} />
            <Kpi label="Dépenses déclarées" value={dh(me.total_expenses)} hint={`dont ${dh(me.personal_expenses)} payées de votre poche`} delay={60} />
            <Kpi label="Solde disponible" value={dh(me.available)} tone={me.available < 0 ? "red" : "green"} hint={me.overrun ? "Dépassement d'avance" : "avance non consommée"} delay={120} />
            <Kpi label="À vous rembourser" value={dh(me.to_reimburse)} tone={me.to_reimburse > 0 ? "amber" : "green"} hint={`déjà remboursé ${dh(me.reimbursed)}`} delay={180} />
          </div>
          <div className="grid gap-4 lg:grid-cols-[320px_1fr]">
            <CollaboratorCard row={me} />
            <Panel title="Raccourcis">
              <div className="flex flex-wrap gap-2 text-sm">
                <Link href="/dashboard/finance/depenses" className="rounded-full border border-border px-4 py-2 font-semibold text-text hover:border-gold-primary">Mes dépenses</Link>
                <Link href="/dashboard/finance/avances" className="rounded-full border border-border px-4 py-2 font-semibold text-text hover:border-gold-primary">Mes avances</Link>
                <Link href="/dashboard/ads/leads" className="rounded-full border border-border px-4 py-2 font-semibold text-text hover:border-gold-primary">Mes leads publicitaires</Link>
              </div>
            </Panel>
          </div>
          <CollaboratorDetail id={me.id} name="vos opérations" period={period.period} />
        </>
      )}
    </FinanceShell>
  );
}
