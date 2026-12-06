"use client";

import { useState, type FormEvent } from "react";
import clsx from "clsx";
import { Download, FileText, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Select } from "@/components/ui/select";
import { ApiError } from "@/lib/api";
import { deleteOwnerPayment, getOwnerStatements, saveOwnerPayment } from "@/lib/finance-module";
import { modal } from "@/lib/modal";
import type { OwnerStatement } from "@/types/finance-module";
import { FinanceShell, LABELS, Panel, PeriodBar, Pill, TONE_TEXT, day, dh, exportExcel, exportPdf, signTone, todayIso, useLoader, usePeriod, type ExportColumn } from "./finance-ui";

type Row = { label: string; amount: number };

function statementRows(s: OwnerStatement): Row[] {
  return [
    { label: "Revenus des réservations", amount: s.revenue },
    { label: "Frais plateformes (Airbnb / Booking)", amount: -s.platform_fees },
    { label: "Commission de l’agence (selon contrat)", amount: -s.commission },
    ...(s.owner_rent ? [{ label: "Loyer dû (location / sous-location)", amount: s.owner_rent }] : []),
    { label: "Charges à sa charge", amount: -s.owner_charges },
    { label: "Dont dépenses avancées par KHADMATONA", amount: s.advanced_by_agency },
    { label: "Remboursements reçus du propriétaire", amount: s.owner_refunds },
    { label: "Montants déjà versés", amount: -s.payouts },
  ];
}

const COLUMNS: ExportColumn<Row>[] = [{ header: "Libellé", value: (r) => r.label, width: 44 }, { header: "Montant (MAD)", value: (r) => r.amount / 100, width: 18 }];

function PaymentForm({ statement, onSaved }: { statement: OwnerStatement; onSaved: () => void }) {
  const [values, setValues] = useState({ type: "payout" as "payout" | "owner_refund", amount: statement.net_due > 0 ? String(statement.net_due / 100) : "", paid_on: todayIso(), payment_method: "transfer", notes: "" });
  const [saving, setSaving] = useState(false);
  async function submit(event: FormEvent) {
    event.preventDefault();
    setSaving(true);
    try {
      await saveOwnerPayment({ owner_contact_id: statement.owner_contact_id, ...values });
      modal.close();
      onSaved();
    } catch (error) {
      modal.error(error instanceof ApiError ? error.message : "Enregistrement impossible.");
    } finally {
      setSaving(false);
    }
  }
  return (
    <form onSubmit={submit} className="flex w-full max-w-md flex-col gap-4">
      <Select label="Type" value={values.type} onChange={(e) => setValues((v) => ({ ...v, type: e.target.value as "payout" | "owner_refund" }))}>
        <option value="payout">Versement au propriétaire</option>
        <option value="owner_refund">Remboursement reçu du propriétaire</option>
      </Select>
      <Field label="Montant (MAD) *" inputMode="decimal" value={values.amount} onChange={(e) => setValues((v) => ({ ...v, amount: e.target.value.replace(",", ".") }))} required />
      <Field label="Date *" type="date" value={values.paid_on} onChange={(e) => setValues((v) => ({ ...v, paid_on: e.target.value }))} required />
      <Select label="Mode de paiement" value={values.payment_method} onChange={(e) => setValues((v) => ({ ...v, payment_method: e.target.value }))}>
        {Object.entries(LABELS.method).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
      </Select>
      <Field label="Commentaire" value={values.notes} onChange={(e) => setValues((v) => ({ ...v, notes: e.target.value }))} />
      <div className="flex justify-end gap-2"><Button type="button" variant="secondary" onClick={() => modal.close()}>Annuler</Button><Button type="submit" disabled={saving}>Enregistrer</Button></div>
    </form>
  );
}

export function OwnerStatementsPage() {
  const periodState = usePeriod("month");
  const { period } = periodState;
  const [selected, setSelected] = useState<number | null>(null);
  const report = useLoader(`${period.from}|${period.to}`, () => getOwnerStatements(period));
  const statements = report.data ?? [];
  const current = statements.find((s) => s.owner_contact_id === selected) ?? statements[0] ?? null;
  const subtitle = (s: OwnerStatement) => `${s.owner_name ?? "Propriétaire"} · du ${day(period.from)} au ${day(period.to)}`;

  async function act(run: () => Promise<unknown>) {
    try { await run(); report.reload(); } catch (error) { modal.error(error instanceof ApiError ? error.message : "Action impossible."); }
  }

  return (
    <FinanceShell title="Relevés propriétaires" subtitle="Générés automatiquement depuis les réservations, les contrats et le journal des dépenses" action={<PeriodBar state={periodState} />}>
      {!statements.length ? (
        <Panel><p className="text-sm text-text-muted">{report.loading ? "Chargement…" : "Aucun propriétaire lié à un bien géré sur la période. Renseignez le propriétaire dans la fiche du bien."}</p></Panel>
      ) : (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-[280px_minmax(0,1fr)]">
          <Panel title="Propriétaires" className="h-fit">
            <ul className="flex flex-col gap-1">
              {statements.map((s) => (
                <li key={s.owner_contact_id}>
                  <button type="button" onClick={() => setSelected(s.owner_contact_id)} aria-pressed={current?.owner_contact_id === s.owner_contact_id}
                    className={clsx("flex w-full items-center justify-between gap-2 rounded-lg px-3 py-2.5 text-start text-sm", current?.owner_contact_id === s.owner_contact_id ? "bg-ink text-white" : "hover:bg-surface-muted")}>
                    <span className="truncate font-semibold">{s.owner_name ?? `#${s.owner_contact_id}`}</span>
                    <span className={clsx("font-mono text-xs", current?.owner_contact_id === s.owner_contact_id ? "text-gold-secondary" : TONE_TEXT[signTone(s.net_due)])}>{dh(s.net_due)}</span>
                  </button>
                </li>
              ))}
            </ul>
          </Panel>
          {current && (
            <Panel title={`Relevé — ${current.owner_name ?? "Propriétaire"}`} action={
              <div className="flex flex-wrap gap-2">
                <button type="button" onClick={() => exportPdf("Relevé propriétaire", subtitle(current), COLUMNS, statementRows(current), [["Net restant à reverser", dh(current.net_due)]])} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border-strong px-3 text-sm font-semibold"><FileText className="h-4 w-4" />PDF</button>
                <button type="button" onClick={() => exportExcel(`releve_${(current.owner_name ?? "proprietaire").replace(/\s+/g, "_")}_${period.from}.xlsx`, "Relevé", COLUMNS, [...statementRows(current), { label: "Net restant à reverser", amount: current.net_due }])} className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-border-strong px-3 text-sm font-semibold"><Download className="h-4 w-4" />Excel</button>
                <Button type="button" size="sm" onClick={() => modal.custom({ title: "Enregistrer un paiement", content: <PaymentForm statement={current} onSaved={report.reload} /> })}>Enregistrer un paiement</Button>
              </div>}>
              <div className="mb-5 overflow-x-auto rounded-xl border border-border">
                <table className="w-full min-w-[640px] text-sm">
                  <thead><tr className="bg-surface-muted text-xs text-text-muted"><th className="px-3 py-2 text-start">Bien</th><th className="px-3 py-2 text-start">Contrat</th><th className="px-3 py-2 text-end">Revenus</th><th className="px-3 py-2 text-end">Commission</th><th className="px-3 py-2 text-end">Charges</th><th className="px-3 py-2 text-end">Dû au propriétaire</th></tr></thead>
                  <tbody>{current.properties.map((p) => (
                    <tr key={p.property_id} className="border-t border-border"><td className="px-3 py-2 font-semibold">{p.title}</td><td className="px-3 py-2"><Pill tone={p.case === "A" ? "purple" : "blue"}>{LABELS.contract[p.contract_type]}{p.case === "B" ? ` · ${p.commission_rate} %` : ""}</Pill></td>
                      <td className="px-3 py-2 text-end font-mono tabular-nums">{dh(p.revenue)}</td><td className="px-3 py-2 text-end font-mono tabular-nums">{p.commission ? dh(p.commission) : "—"}</td><td className="px-3 py-2 text-end font-mono tabular-nums">{dh(p.owner_charges)}</td><td className={clsx("px-3 py-2 text-end font-mono font-semibold tabular-nums", TONE_TEXT[signTone(p.owner_due)])}>{dh(p.owner_due)}</td></tr>
                  ))}</tbody>
                </table>
              </div>
              <div className="grid grid-cols-1 gap-x-8 sm:grid-cols-2">
                {statementRows(current).map((r) => (
                  <div key={r.label} className="flex justify-between gap-3 border-b border-border py-2 text-sm"><span>{r.label}</span><span className={clsx("font-mono font-semibold tabular-nums", r.amount < 0 && TONE_TEXT.red)}>{r.amount < 0 ? `− ${dh(-r.amount)}` : dh(r.amount)}</span></div>
                ))}
              </div>
              <div className={clsx("mt-4 flex items-center justify-between rounded-xl px-4 py-3", current.net_due >= 0 ? "bg-gradient-gold text-ink" : "bg-red-500/15 text-red-700 dark:text-red-300")}>
                <span className="font-bold">{current.net_due >= 0 ? "Net restant à reverser" : "Montant dû par le propriétaire"}</span>
                <span className="font-mono text-xl font-bold tabular-nums">{dh(Math.abs(current.net_due))}</span>
              </div>
              {current.payments.length > 0 && (
                <div className="mt-5">
                  <h3 className="mb-2 text-sm font-bold text-text">Paiements de la période</h3>
                  <ul className="flex flex-col gap-1.5">{current.payments.map((p) => (
                    <li key={p.id} className="flex items-center justify-between gap-3 rounded-lg border border-border px-3 py-2 text-sm">
                      <span>{day(p.paid_on)} · {p.type === "payout" ? "Versement au propriétaire" : "Remboursement reçu"} · {LABELS.method[p.payment_method]}</span>
                      <span className="flex items-center gap-2"><span className="font-mono font-semibold">{dh(p.amount)}</span>
                        <button type="button" aria-label="Supprimer le paiement" onClick={() => modal.confirm({ message: "Supprimer ce paiement ?", confirmLabel: "Supprimer", cancelLabel: "Retour", onConfirm: () => act(() => deleteOwnerPayment(p.id)) })} className="flex h-8 w-8 items-center justify-center rounded-md text-red-600 hover:bg-red-500/10"><Trash2 className="h-4 w-4" /></button></span>
                    </li>
                  ))}</ul>
                </div>
              )}
            </Panel>
          )}
        </div>
      )}
    </FinanceShell>
  );
}
