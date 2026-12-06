"use client";

import { useEffect, useState, type FormEvent } from "react";
import clsx from "clsx";
import { Check, Trash2, X } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Field } from "@/components/ui/field";
import { Pagination } from "@/components/ui/pagination";
import { Select } from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { ApiError } from "@/lib/api";
import { deleteAdvance, getCollaborators, getExpenseOptions, listAdvances, saveAdvance, setAdvanceStatus } from "@/lib/finance-module";
import { modal } from "@/lib/modal";
import type { AdvanceType, AdvanceValues, ExpenseOptions } from "@/types/finance-module";
import { CollaboratorCard, CollaboratorDetail } from "./collaborator-card";
import { FinanceShell, LABELS, Panel, PeriodBar, Pill, day, dh, statusTone, todayIso, useFinanceRole, useLoader, usePeriod } from "./finance-ui";

function AdvanceForm({ type, onSaved }: { type: AdvanceType; onSaved: () => void }) {
  const { canManage, user } = useFinanceRole();
  const [options, setOptions] = useState<ExpenseOptions | null>(null);
  const [values, setValues] = useState<AdvanceValues>({ type, user_id: "", counterparty_id: "", amount: "", occurred_on: todayIso(), payment_method: "cash", notes: "" });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);
  useEffect(() => { getExpenseOptions().then(setOptions).catch(() => modal.error("Impossible de charger les collaborateurs.")); }, []);
  const set = <K extends keyof AdvanceValues>(key: K, value: AdvanceValues[K]) => setValues((v) => ({ ...v, [key]: value }));
  const people = options?.all_collaborators ?? [];
  const self = String(user?.id ?? "");

  const copy = {
    advance: { title: "Avance remise", who: "Collaborateur qui reçoit l’avance *", from: "Remise par" },
    return: { title: "Restitution de fonds", who: "Collaborateur qui restitue *", from: "Fonds rendus à" },
    reimbursement: { title: "Remboursement", who: "Collaborateur remboursé *", from: "Payé par" },
  }[type];

  async function submit(event: FormEvent) {
    event.preventDefault();
    setSaving(true);
    setErrors({});
    const payload = { ...values };
    if (!canManage) {
      if (type === "advance") payload.counterparty_id = self;
      else payload.user_id = self;
    }
    try {
      await saveAdvance(payload);
      modal.close();
      onSaved();
    } catch (error) {
      if (error instanceof ApiError && Object.keys(error.errors).length) setErrors(Object.fromEntries(Object.entries(error.errors).map(([k, m]) => [k, m[0] ?? ""])));
      else modal.error(error instanceof ApiError ? error.message : "Enregistrement impossible.");
    } finally {
      setSaving(false);
    }
  }

  if (!options) return <p className="p-4 text-sm text-text-muted">Chargement…</p>;
  return (
    <form onSubmit={submit} className="flex w-full max-w-xl flex-col gap-4">
      <p className="rounded-lg bg-ink px-3 py-2 text-xs text-white/80"><span className="font-bold text-gold-secondary">Rappel :</span> une avance n’est pas une dépense. Seules les dépenses payées avec l’avance sont des charges.</p>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Select label={copy.who} value={!canManage && type !== "advance" ? self : values.user_id} disabled={!canManage && type !== "advance"} onChange={(e) => set("user_id", e.target.value)} error={errors.user_id} required>
          <option value="">Choisir…</option>
          {people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
        </Select>
        <Select label={copy.from} value={!canManage && type === "advance" ? self : values.counterparty_id} disabled={!canManage && type === "advance"} onChange={(e) => set("counterparty_id", e.target.value)} error={errors.counterparty_id}>
          <option value="">Caisse / compte agence</option>
          {people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
        </Select>
        <Field label="Montant (MAD) *" inputMode="decimal" value={values.amount} onChange={(e) => set("amount", e.target.value.replace(",", "."))} error={errors.amount} required />
        <Field label="Date *" type="date" value={values.occurred_on} onChange={(e) => set("occurred_on", e.target.value)} error={errors.occurred_on} required />
        <Select label="Mode de paiement" value={values.payment_method} onChange={(e) => set("payment_method", e.target.value as AdvanceValues["payment_method"])}>
          {Object.entries(LABELS.method).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
        </Select>
      </div>
      <Textarea label="Motif / commentaire" value={values.notes} onChange={(e) => set("notes", e.target.value)} rows={2} />
      {!canManage && <p className="text-xs text-text-muted">L’opération sera envoyée pour validation.</p>}
      <div className="flex justify-end gap-2">
        <Button type="button" variant="secondary" onClick={() => modal.close()}>Annuler</Button>
        <Button type="submit" disabled={saving}>{saving ? "Enregistrement…" : `Enregistrer : ${copy.title.toLowerCase()}`}</Button>
      </div>
    </form>
  );
}

export function AdvancesPage() {
  const { canManage } = useFinanceRole();
  const periodState = usePeriod("month");
  const { period } = periodState;
  const [tab, setTab] = useState<"" | AdvanceType>("");
  const [page, setPage] = useState(1);
  const [selected, setSelected] = useState<number | null>(null);
  const balances = useLoader(`${period.from}|${period.to}`, () => getCollaborators(period));
  const ops = useLoader(`${period.from}|${period.to}|${tab}|${page}`, () => listAdvances({ ...period, type: tab || undefined, page, per_page: 25 }));
  const reload = () => { balances.reload(); ops.reload(); };

  const open = (type: AdvanceType) => modal.custom({ title: { advance: "Nouvelle avance", return: "Restitution de fonds", reimbursement: "Remboursement d’un collaborateur" }[type], content: <AdvanceForm type={type} onSaved={reload} /> });
  async function act(run: () => Promise<unknown>) {
    try { await run(); reload(); } catch (error) { modal.error(error instanceof ApiError ? error.message : "Action impossible."); }
  }
  const owed = (balances.data ?? []).filter((b) => b.to_reimburse > 0);
  const selectedRow = balances.data?.find((b) => b.id === selected);

  return (
    <FinanceShell title={canManage ? "Avances & Remboursements" : "Mes avances"} subtitle="Fonds remis aux collaborateurs, restitutions et remboursements des dépenses personnelles"
      action={<div className="flex flex-wrap items-center gap-2"><PeriodBar state={periodState} />
        <Button type="button" variant="secondary" onClick={() => open("return")}>Restitution</Button>
        {canManage && <Button type="button" variant="secondary" onClick={() => open("reimbursement")}>Rembourser</Button>}
        <Button type="button" onClick={() => open("advance")}>{canManage ? "+ Nouvelle avance" : "+ Remettre des fonds"}</Button></div>}>
      <div className="flex gap-3 rounded-xl bg-ink px-4 py-3 text-sm text-white/85">
        <span className="shrink-0 font-bold text-gold-secondary">Règle</span>
        <span>Une avance n’est jamais comptée comme une dépense : elle déplace de l’argent vers un collaborateur. Seule la dépense payée avec cette avance devient une charge.</span>
      </div>

      <Panel title="Soldes en temps réel">
        {!balances.data ? <p className="text-sm text-text-muted">Chargement…</p> : (
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            {balances.data.map((row, i) => <CollaboratorCard key={row.id} row={row} delay={i * 50} selected={row.id === selected} onSelect={() => setSelected(row.id === selected ? null : row.id)} />)}
          </div>
        )}
        {selectedRow && <div className="mt-4"><CollaboratorDetail id={selectedRow.id} name={selectedRow.name} period={period} /></div>}
      </Panel>

      {canManage && owed.length > 0 && (
        <Panel title="Remboursements dus aux collaborateurs">
          <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
            {owed.map((b) => (
              <div key={b.id} className="flex items-center justify-between gap-3 rounded-xl border border-red-500/30 bg-red-500/5 p-4">
                <div><p className="font-semibold text-text">{b.name} · <span className="text-red-600 dark:text-red-400">{dh(b.to_reimburse)}</span></p>
                  <p className="text-xs text-text-muted">{b.overrun ? `Dépassement d’avance ${dh(-b.available)}` : ""}{b.overrun && b.personal_expenses ? " · " : ""}{b.personal_expenses ? `Fonds personnels ${dh(b.personal_expenses)}` : ""}</p></div>
                <Button type="button" size="sm" variant="secondary" onClick={() => open("reimbursement")}>Rembourser</Button>
              </div>
            ))}
          </div>
        </Panel>
      )}

      <Panel title="Historique des opérations" action={
        <div role="group" aria-label="Type" className="flex flex-wrap gap-1.5">
          {([["", "Toutes"], ["advance", "Avances"], ["return", "Restitutions"], ["reimbursement", "Remboursements"]] as const).map(([key, label]) => (
            <button key={key} type="button" onClick={() => { setTab(key); setPage(1); }} aria-pressed={tab === key}
              className={clsx("min-h-9 rounded-full border px-3.5 text-sm font-semibold", tab === key ? "border-ink bg-ink text-gold-secondary" : "border-border text-text-muted")}>{label}</button>
          ))}
        </div>}>
        <div className="overflow-x-auto rounded-xl border border-border">
          <table className="w-full min-w-[900px] text-[0.82rem]">
            <thead><tr className="bg-ink text-white"><th className="px-3 py-3 text-start">Réf.</th><th className="px-3 py-3 text-start">Date</th><th className="px-3 py-3 text-start">Type</th><th className="px-3 py-3 text-start">Collaborateur</th><th className="px-3 py-3 text-start">Contrepartie</th><th className="px-3 py-3 text-start">Motif</th><th className="px-3 py-3 text-end">Montant</th><th className="px-3 py-3 text-start">Statut</th><th className="px-3 py-3 text-end">Actions</th></tr></thead>
            <tbody>
              {!ops.data?.items.length ? <tr><td colSpan={9} className="px-4 py-10 text-center text-text-muted">{ops.loading ? "Chargement…" : "Aucune opération sur la période."}</td></tr> : ops.data.items.map((a) => (
                <tr key={a.id} className="border-t border-border hover:bg-gold-primary/5">
                  <td className="px-3 py-2.5 font-mono text-xs text-text-muted">{a.reference}</td>
                  <td className="px-3 py-2.5 whitespace-nowrap">{day(a.occurred_on)}</td>
                  <td className="px-3 py-2.5"><Pill tone={a.type === "advance" ? "gold" : a.type === "return" ? "blue" : "green"}>{LABELS.advance[a.type]}</Pill></td>
                  <td className="px-3 py-2.5 font-semibold">{a.user_name}</td>
                  <td className="px-3 py-2.5">{a.counterparty_name ?? "Caisse agence"}</td>
                  <td className="px-3 py-2.5 text-text-muted">{a.notes ?? "—"}</td>
                  <td className="px-3 py-2.5 text-end font-mono font-bold tabular-nums">{dh(a.amount)}</td>
                  <td className="px-3 py-2.5"><Pill tone={statusTone(a.status)}>{LABELS.status[a.status]}</Pill></td>
                  <td className="px-3 py-2.5"><div className="flex justify-end gap-1">
                    {canManage && a.status === "pending" && <>
                      <button type="button" aria-label="Valider" title="Valider" onClick={() => act(() => setAdvanceStatus(a.id, "validated"))} className="flex h-8 w-8 items-center justify-center rounded-md bg-emerald-500/15 text-emerald-700 dark:text-emerald-400"><Check className="h-4 w-4" /></button>
                      <button type="button" aria-label="Rejeter" title="Rejeter" onClick={() => act(() => setAdvanceStatus(a.id, "rejected"))} className="flex h-8 w-8 items-center justify-center rounded-md bg-red-500/15 text-red-700 dark:text-red-400"><X className="h-4 w-4" /></button>
                    </>}
                    {(canManage || a.status === "pending") && <button type="button" aria-label="Supprimer" title="Supprimer" onClick={() => modal.confirm({ message: `Supprimer l’opération ${a.reference ?? ""} ?`, confirmLabel: "Supprimer", cancelLabel: "Retour", onConfirm: () => act(() => deleteAdvance(a.id)) })} className="flex h-8 w-8 items-center justify-center rounded-md border border-border text-red-600"><Trash2 className="h-4 w-4" /></button>}
                  </div></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {ops.data?.pagination && <Pagination pagination={ops.data.pagination} onPageChange={setPage} />}
      </Panel>
    </FinanceShell>
  );
}
