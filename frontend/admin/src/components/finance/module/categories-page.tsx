"use client";

import { useState, type FormEvent } from "react";
import { Button } from "@/components/ui/button";
import { ApiError } from "@/lib/api";
import { createCategory, getExpenseOptions, updateCategory } from "@/lib/finance-module";
import { modal } from "@/lib/modal";
import { FinanceShell, Panel, Pill, useLoader } from "./finance-ui";

export function CategoriesPage() {
  const options = useLoader("categories", () => getExpenseOptions());
  const [name, setName] = useState("");

  async function act(run: () => Promise<unknown>) {
    try { await run(); options.reload(); } catch (error) { modal.error(error instanceof ApiError ? error.message : "Action impossible."); }
  }
  function add(event: FormEvent) {
    event.preventDefault();
    if (!name.trim()) return;
    act(async () => { await createCategory(name.trim()); setName(""); });
  }

  return (
    <FinanceShell title="Catégories de dépenses" subtitle="Ajoutez vos propres catégories ou désactivez celles que vous n’utilisez pas">
      <Panel>
        <form onSubmit={add} className="mb-5 flex flex-wrap gap-2">
          <label htmlFor="new-category" className="sr-only">Nouvelle catégorie</label>
          <input id="new-category" value={name} onChange={(e) => setName(e.target.value)} placeholder="Nouvelle catégorie (ex. Jardinage)" maxLength={80} className="min-h-11 min-w-[240px] flex-1 rounded-lg border border-border-strong bg-surface px-3 text-sm text-text" />
          <Button type="submit">Ajouter</Button>
        </form>
        <ul className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
          {options.data?.categories.map((c) => (
            <li key={c.id} className="flex items-center justify-between gap-3 rounded-lg border border-border px-3 py-2.5">
              <span className="flex items-center gap-2 text-sm font-semibold text-text">{c.name}{!c.is_active && <Pill tone="gray">Désactivée</Pill>}</span>
              <button type="button" onClick={() => act(() => updateCategory(c.id, { name: c.name, is_active: !c.is_active }))} className="min-h-9 rounded-md border border-border px-3 text-xs font-semibold text-text-muted hover:border-gold-primary">
                {c.is_active ? "Désactiver" : "Activer"}
              </button>
            </li>
          ))}
        </ul>
      </Panel>
    </FinanceShell>
  );
}
