"use client";

import { getTeamFunnel, type TeamFunnelRow } from "@/lib/finance-module";
import { Skeleton } from "@/components/ui/skeleton";
import { FinanceShell, Kpi, Panel, PeriodBar, dh, percent, useLoader, usePeriod } from "./finance-ui";

const rate = (part: number, total: number): number | null => (total > 0 ? (part / total) * 100 : null);

const STEPS: { key: keyof TeamFunnelRow; label: string }[] = [
  { key: "leads", label: "Leads reçus" },
  { key: "visits", label: "Visites programmées" },
  { key: "visits_done", label: "Visites faites" },
  { key: "contracts", label: "Contrats créés" },
  { key: "contracts_signed", label: "Contrats signés" },
];

/** Manager view: how each commercial turns leads into visits, contracts and commissions. */
export function TeamFunnelPage() {
  const periodState = usePeriod("month");
  const { period } = periodState;
  const funnel = useLoader(`${period.from}|${period.to}`, () => getTeamFunnel(period));
  const data = funnel.data;
  const t = data?.totals;
  const top = t ? Math.max(1, ...STEPS.map((s) => Number(t[s.key as keyof typeof t] ?? 0))) : 1;

  return (
    <FinanceShell title="Performance de l’équipe" subtitle="Du lead à la commission, par commercial" action={<PeriodBar state={periodState} />}>
      {funnel.error && <p className="rounded-lg bg-error-surface p-3 text-sm text-error">{funnel.error}</p>}
      {!data || !t ? <Skeleton className="h-72 w-full" /> : (
        <>
          <section aria-label="Indicateurs" className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <Kpi delay={0} label="Leads reçus" value={String(t.leads)} hint={`${t.conversations} conversation(s) WhatsApp`} />
            <Kpi delay={50} label="Lead → visite" value={percent(rate(t.visits, t.leads))} tone="blue" hint={`${t.visits_done} visite(s) faite(s) sur ${t.visits}`} />
            <Kpi delay={100} label="Contrats signés" value={String(t.contracts_signed)} tone="green" hint={`${t.contracts} contrat(s) créé(s)`} />
            <Kpi delay={150} label="Honoraires / commissions" value={dh(t.fees_cents)} dark hint={`commissions ${dh(t.commissions_cents)}`} />
          </section>

          <Panel title="Entonnoir">
            <div className="space-y-2">
              {STEPS.map((step) => {
                const value = Number(t[step.key as keyof typeof t] ?? 0);
                return (
                  <div key={step.key} className="flex items-center gap-3 text-sm">
                    <span className="w-40 shrink-0 text-text-muted">{step.label}</span>
                    <div className="h-6 flex-1 overflow-hidden rounded-full bg-surface-muted">
                      <div className="h-full rounded-full bg-gradient-gold" style={{ width: `${Math.max(2, (value / top) * 100)}%` }} />
                    </div>
                    <span className="w-12 text-end font-semibold text-text">{value}</span>
                  </div>
                );
              })}
            </div>
          </Panel>

          <Panel title="Par commercial">
            {!data.rows.length ? <p className="text-sm text-text-muted">Aucune activité sur la période.</p> : (
              <div className="overflow-x-auto">
                <table className="w-full min-w-[820px] text-sm">
                  <thead>
                    <tr className="border-b border-border text-start text-xs uppercase tracking-wide text-text-muted">
                      <th className="py-2 text-start">Commercial</th>
                      <th className="py-2 text-end">Leads</th>
                      <th className="py-2 text-end">WhatsApp</th>
                      <th className="py-2 text-end">Visites (faites)</th>
                      <th className="py-2 text-end">Lead → visite</th>
                      <th className="py-2 text-end">Contrats (signés)</th>
                      <th className="py-2 text-end">Honoraires</th>
                      <th className="py-2 text-end">Commissions</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.rows.map((row) => (
                      <tr key={row.user_id ?? "none"} className="border-b border-border last:border-b-0">
                        <td className="py-2 font-semibold text-text">{row.name ?? <span className="italic text-text-muted">Non assigné</span>}</td>
                        <td className="py-2 text-end">{row.leads}</td>
                        <td className="py-2 text-end">{row.conversations}</td>
                        <td className="py-2 text-end">{row.visits} ({row.visits_done})</td>
                        <td className="py-2 text-end">{percent(rate(row.visits, row.leads))}</td>
                        <td className="py-2 text-end">{row.contracts} ({row.contracts_signed})</td>
                        <td className="py-2 text-end">{dh(row.fees_cents)}</td>
                        <td className="py-2 text-end">{dh(row.commissions_cents)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Panel>
        </>
      )}
    </FinanceShell>
  );
}
