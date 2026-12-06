"use client";

import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import clsx from "clsx";
import { Check, Download, FileText, Paperclip, Pencil, Plus, Search, Trash2, X } from "lucide-react";
import { Pagination } from "@/components/ui/pagination";
import { ApiError } from "@/lib/api";
import { deleteExpense, getExpenseOptions, listExpenses, receiptUrl, setExpenseRebill, setExpenseStatus } from "@/lib/finance-module";
import { modal } from "@/lib/modal";
import type { Expense, ExpenseFilters, ExpenseOptions } from "@/types/finance-module";
import { ExpenseForm } from "./expense-form";
import { FinanceShell, LABELS, PeriodBar, Pill, day, dh, exportExcel, exportPdf, partyTone, statusTone, useDebounced, useFinanceRole, useLoader, usePeriod, type ExportColumn } from "./finance-ui";

const COLUMNS: ExportColumn<Expense>[] = [
  { header: "Référence", value: (e) => e.reference ?? "", width: 16 },
  { header: "Date", value: (e) => day(e.paid_on), width: 12 },
  { header: "Payé par", value: (e) => e.paid_by_name ?? "", width: 16 },
  { header: "Catégorie", value: (e) => e.category ?? "", width: 18 },
  { header: "Désignation", value: (e) => e.label, width: 34 },
  { header: "Appartement / Agence", value: (e) => (e.scope === "general" ? "Agence (général)" : e.property_title ?? ""), width: 28 },
  { header: "Type de contrat", value: (e) => (e.contract_type ? LABELS.contract[e.contract_type] : "—"), width: 18 },
  { header: "Source des fonds", value: (e) => LABELS.funding[e.funding_source], width: 16 },
  { header: "À charge de", value: (e) => LABELS.party[e.charged_to], width: 14 },
  { header: "Montant (MAD)", value: (e) => e.amount / 100, width: 14 },
  { header: "Justificatif", value: (e) => (e.has_receipt ? "Oui" : "Non"), width: 11 },
  { header: "Statut", value: (e) => statusText(e), width: 16 },
];

function statusText(e: Expense): string {
  if (e.status !== "validated") return LABELS.status[e.status];
  if (e.rebillable) return e.rebill_status === "done" ? "Refacturée" : "À refacturer";
  return "Validée";
}

function StatusCell({ expense }: { expense: Expense }) {
  if (expense.status !== "validated") return <Pill tone={statusTone(expense.status)}>{LABELS.status[expense.status]}</Pill>;
  if (expense.rebillable) return <Pill tone={expense.rebill_status === "done" ? "green" : "amber"}>{expense.rebill_status === "done" ? "Refacturée" : "À refacturer"}</Pill>;
  if (expense.funding_source === "personal") return <Pill tone="red">À rembourser</Pill>;
  return <Pill tone="green">Validée</Pill>;
}

export function ExpenseJournalPage() {
  const params = useSearchParams();
  const { canManage, user } = useFinanceRole();
  const periodState = usePeriod("month");
  const { period } = periodState;
  const [search, setSearch] = useState("");
  const [filters, setFilters] = useState<ExpenseFilters>({ status: params.get("status") ?? "", scope: "", category_id: "", paid_by: "", funding_source: "", charged_to: "", sort: "-paid_on" });
  const [pageState, setPageState] = useState({ key: "", page: 1 });
  const [showFilters, setShowFilters] = useState(Boolean(params.get("status")));
  const [options, setOptions] = useState<ExpenseOptions | null>(null);
  const debounced = useDebounced(search, 250);
  // Back to page 1 whenever the search or period changes.
  const pageKey = `${debounced}|${period.from}|${period.to}`;
  const page = pageState.key === pageKey ? pageState.page : 1;
  const setPage = (next: number) => setPageState({ key: pageKey, page: next });
  const request: ExpenseFilters = { ...filters, ...period, search: debounced, page, per_page: 25 };
  const list = useLoader(JSON.stringify(request), () => listExpenses(request));

  useEffect(() => { getExpenseOptions().then(setOptions).catch(() => undefined); }, []);

  const setFilter = (key: keyof ExpenseFilters, value: string) => { setFilters((f) => ({ ...f, [key]: value })); setPage(1); };
  const sortBy = (column: "paid_on" | "amount" | "reference") => setFilter("sort", filters.sort === `-${column}` ? column : `-${column}`);
  const sortMark = (column: string) => (filters.sort === column ? " ▲" : filters.sort === `-${column}` ? " ▼" : "");
  const open = (existing?: Expense) => modal.custom({ title: existing ? `Modifier ${existing.reference ?? ""}` : "Nouvelle dépense", content: <ExpenseForm existing={existing} onSaved={list.reload} /> });

  async function act(run: () => Promise<unknown>) {
    try { await run(); list.reload(); } catch (error) { modal.error(error instanceof ApiError ? error.message : "Action impossible."); }
  }
  function remove(expense: Expense) {
    modal.confirm({ message: `Annuler la dépense « ${expense.label} » ? Elle sera retirée de tous les calculs.`, confirmLabel: "Annuler la dépense", cancelLabel: "Retour", onConfirm: () => act(() => deleteExpense(expense.id)) });
  }
  async function exportAll(kind: "xlsx" | "pdf") {
    try {
      const all = await listExpenses({ ...request, page: 1, per_page: 5000 });
      const subtitle = `Période du ${day(period.from)} au ${day(period.to)} · ${all.items.length} dépenses · total ${dh(all.total_amount)}`;
      if (kind === "xlsx") await exportExcel(`depenses_${period.from}_${period.to}.xlsx`, "Dépenses", COLUMNS, all.items);
      else exportPdf("Journal des dépenses", subtitle, COLUMNS, all.items, [["Total", dh(all.total_amount)]]);
    } catch (error) {
      modal.error(error instanceof ApiError ? error.message : "Export impossible.");
    }
  }

  const data = list.data;
  const canEdit = (e: Expense) => canManage || (e.status === "pending" && (e.paid_by === user?.id || e.created_by === user?.id));
  const selectClass = "min-h-10 rounded-lg border border-border-strong bg-surface px-3 text-sm text-text";

  return (
    <FinanceShell title={canManage ? "Journal des dépenses" : "Mes dépenses"} subtitle={canManage ? "Chaque dépense est enregistrée une seule fois et alimente tous les tableaux" : "Vos dépenses, avec leurs justificatifs et leur statut de validation"}
      action={<div className="flex flex-wrap items-center gap-2"><PeriodBar state={periodState} />
        <button type="button" onClick={() => open()} className="inline-flex min-h-11 items-center gap-2 rounded-full bg-gradient-gold px-5 text-sm font-bold text-ink shadow-sm hover:brightness-110"><Plus className="h-4 w-4" />Nouvelle dépense</button></div>}>
      <section className="rounded-2xl border border-border bg-surface p-4 shadow-sm sm:p-5">
        <div className="mb-4 flex flex-wrap items-center gap-2">
          <label className="flex min-h-11 min-w-[240px] flex-1 items-center gap-2 rounded-lg border border-border-strong px-3 text-sm">
            <Search className="h-4 w-4 text-text-muted" aria-hidden="true" />
            <span className="sr-only">Rechercher</span>
            <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Rechercher (réf., désignation, appartement, collaborateur…)" className="min-w-0 flex-1 bg-transparent text-text outline-none" />
          </label>
          <button type="button" onClick={() => setShowFilters((v) => !v)} aria-expanded={showFilters} className={clsx("min-h-11 rounded-lg border px-4 text-sm font-semibold", showFilters ? "border-gold-primary text-gold-primary" : "border-border-strong text-text")}>Filtres</button>
          <button type="button" onClick={() => exportAll("xlsx")} className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border-strong px-4 text-sm font-semibold text-text"><Download className="h-4 w-4" />Excel</button>
          <button type="button" onClick={() => exportAll("pdf")} className="inline-flex min-h-11 items-center gap-2 rounded-lg border border-border-strong px-4 text-sm font-semibold text-text"><FileText className="h-4 w-4" />PDF</button>
        </div>
        {showFilters && (
          <div className="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-3 lg:grid-cols-6">
            <select aria-label="Statut" className={selectClass} value={filters.status} onChange={(e) => setFilter("status", e.target.value)}>
              <option value="">Tous les statuts</option><option value="pending">En attente</option><option value="validated">Validées</option><option value="rejected">Rejetées</option><option value="to_rebill">À refacturer</option>
            </select>
            <select aria-label="Type" className={selectClass} value={filters.scope} onChange={(e) => setFilter("scope", e.target.value)}>
              <option value="">Agence + appartements</option><option value="general">Dépenses générales</option><option value="property">Dépenses appartements</option>
            </select>
            <select aria-label="Catégorie" className={selectClass} value={filters.category_id} onChange={(e) => setFilter("category_id", e.target.value)}>
              <option value="">Toutes catégories</option>{options?.categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
            {canManage && (
              <select aria-label="Payé par" className={selectClass} value={filters.paid_by} onChange={(e) => setFilter("paid_by", e.target.value)}>
                <option value="">Tous les collaborateurs</option>{options?.collaborators.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
            )}
            <select aria-label="Source des fonds" className={selectClass} value={filters.funding_source} onChange={(e) => setFilter("funding_source", e.target.value)}>
              <option value="">Toutes sources</option>{Object.entries(LABELS.funding).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
            </select>
            <select aria-label="À charge de" className={selectClass} value={filters.charged_to} onChange={(e) => setFilter("charged_to", e.target.value)}>
              <option value="">Toutes parties</option>{Object.entries(LABELS.party).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
            </select>
          </div>
        )}

        <div className="overflow-x-auto rounded-xl border border-border">
          <table className="w-full min-w-[1280px] text-[0.82rem]">
            <thead>
              <tr className="bg-ink text-start text-white">
                <th className="px-3 py-3 text-start"><button type="button" onClick={() => sortBy("reference")}>Réf.{sortMark("reference")}</button></th>
                <th className="px-3 py-3 text-start"><button type="button" onClick={() => sortBy("paid_on")}>Date{sortMark("paid_on")}</button></th>
                <th className="px-3 py-3 text-start">Payé par</th><th className="px-3 py-3 text-start">Catégorie</th><th className="px-3 py-3 text-start">Désignation</th>
                <th className="px-3 py-3 text-start">Appartement / Agence</th><th className="px-3 py-3 text-start">Contrat</th><th className="px-3 py-3 text-start">Source</th>
                <th className="px-3 py-3 text-start">À charge de</th>
                <th className="px-3 py-3 text-end"><button type="button" onClick={() => sortBy("amount")}>Montant{sortMark("amount")}</button></th>
                <th className="px-3 py-3 text-start">Justif.</th><th className="px-3 py-3 text-start">Statut</th><th className="px-3 py-3 text-end">Actions</th>
              </tr>
            </thead>
            <tbody className={clsx(list.loading && "opacity-60")}>
              {!data?.items.length ? (
                <tr><td colSpan={13} className="px-4 py-10 text-center text-text-muted">{list.loading ? "Chargement…" : "Aucune dépense sur la période."}</td></tr>
              ) : data.items.map((e) => (
                <tr key={e.id} className="border-t border-border hover:bg-gold-primary/5">
                  <td className="px-3 py-2.5 font-mono text-xs text-text-muted">{e.reference}</td>
                  <td className="px-3 py-2.5 whitespace-nowrap">{day(e.paid_on)}</td>
                  <td className="px-3 py-2.5 font-semibold">{e.paid_by_name}</td>
                  <td className="px-3 py-2.5">{e.category}</td>
                  <td className="max-w-[260px] px-3 py-2.5"><span className="line-clamp-2">{e.label}</span></td>
                  <td className="max-w-[220px] px-3 py-2.5"><span className="line-clamp-2">{e.scope === "general" ? "Agence (général)" : e.property_title}</span></td>
                  <td className="px-3 py-2.5 text-text-muted">{e.contract_type ? LABELS.contract[e.contract_type] : "—"}</td>
                  <td className="px-3 py-2.5"><Pill tone={e.funding_source === "personal" ? "red" : e.funding_source === "advance" ? "gold" : "blue"}>{LABELS.funding[e.funding_source]}</Pill></td>
                  <td className="px-3 py-2.5"><Pill tone={partyTone(e.charged_to)}>{LABELS.party[e.charged_to]}</Pill></td>
                  <td className="px-3 py-2.5 text-end font-mono font-bold whitespace-nowrap tabular-nums">{dh(e.amount)}</td>
                  <td className="px-3 py-2.5">{e.has_receipt ? <a href={receiptUrl(e.id)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-gold-primary hover:underline"><Paperclip className="h-3.5 w-3.5" />Voir</a> : <span className="text-text-muted">—</span>}</td>
                  <td className="px-3 py-2.5"><StatusCell expense={e} /></td>
                  <td className="px-3 py-2.5">
                    <div className="flex justify-end gap-1">
                      {canManage && e.status === "pending" && <>
                        <button type="button" title="Valider" aria-label="Valider" onClick={() => act(() => setExpenseStatus(e.id, "validated"))} className="flex h-8 w-8 items-center justify-center rounded-md bg-emerald-500/15 text-emerald-700 hover:bg-emerald-500/25 dark:text-emerald-400"><Check className="h-4 w-4" /></button>
                        <button type="button" title="Rejeter" aria-label="Rejeter" onClick={() => act(() => setExpenseStatus(e.id, "rejected"))} className="flex h-8 w-8 items-center justify-center rounded-md bg-red-500/15 text-red-700 hover:bg-red-500/25 dark:text-red-400"><X className="h-4 w-4" /></button>
                      </>}
                      {canManage && e.status === "validated" && e.rebillable && e.rebill_status === "pending" && (
                        <button type="button" title="Marquer refacturée" onClick={() => act(() => setExpenseRebill(e.id, "done"))} className="h-8 rounded-md bg-amber-400/20 px-2 text-xs font-semibold text-amber-800 dark:text-amber-300">Refacturée</button>
                      )}
                      {canEdit(e) && <button type="button" title="Modifier" aria-label="Modifier" onClick={() => open(e)} className="flex h-8 w-8 items-center justify-center rounded-md border border-border hover:border-gold-primary"><Pencil className="h-4 w-4" /></button>}
                      {canEdit(e) && <button type="button" title="Annuler" aria-label="Annuler la dépense" onClick={() => remove(e)} className="flex h-8 w-8 items-center justify-center rounded-md border border-border text-red-600 hover:border-red-500"><Trash2 className="h-4 w-4" /></button>}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-gradient-gold px-4 py-3 text-ink">
          <span className="font-bold">Total : {dh(data?.total_amount ?? 0)}</span>
          <span className="text-sm">{data?.pagination.total ?? 0} dépense(s)</span>
        </div>
        {data?.pagination && <Pagination pagination={data.pagination} onPageChange={setPage} />}
      </section>
    </FinanceShell>
  );
}
