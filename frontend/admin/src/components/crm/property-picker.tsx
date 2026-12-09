"use client";

import { useEffect, useState } from "react";
import { Building2, Search } from "lucide-react";
import { modal } from "@/lib/modal";
import { searchCrmProperties } from "@/lib/whatsapp";

type PickedProperty = { id: number; title: string };

function PropertyPicker({ title, action, onPick }: { title: string; action: string; onPick: (p: PickedProperty) => Promise<void> | void }) {
  const [search, setSearch] = useState("");
  const [results, setResults] = useState<PickedProperty[] | null>(null);
  const [busy, setBusy] = useState<number | null>(null);

  useEffect(() => {
    let cancelled = false;
    const timer = setTimeout(() => {
      searchCrmProperties(search.trim())
        .then((r) => !cancelled && setResults(r))
        .catch(() => !cancelled && setResults([]));
    }, 250);
    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [search]);

  async function pick(p: PickedProperty) {
    setBusy(p.id);
    try {
      await onPick(p);
      modal.close();
    } catch (caught) {
      modal.error(caught instanceof Error ? caught.message : "Action impossible.");
    } finally {
      setBusy(null);
    }
  }

  return (
    <div className="ads-light flex w-full min-w-0 flex-col gap-3 rounded-xl bg-white p-1 text-[#1A1D23]">
      <h2 className="font-display text-xl font-semibold">{title}</h2>
      <div className="relative">
        <Search className="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-text-muted" aria-hidden="true" />
        <input
          autoFocus
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="Rechercher un bien (titre)…"
          className="w-full rounded-xl border border-border bg-surface-muted py-2.5 ps-9 pe-3 text-sm outline-none focus:border-[#16A34A] focus:bg-white"
        />
      </div>
      <ul className="max-h-[50vh] overflow-y-auto rounded-xl border border-border">
        {results === null && <li className="p-3 text-sm text-text-muted">Chargement…</li>}
        {results?.length === 0 && <li className="p-3 text-sm text-text-muted">Aucun bien trouvé.</li>}
        {results?.map((p) => (
          <li key={p.id} className="flex items-center gap-3 border-b border-border px-3 py-2.5 last:border-b-0">
            <Building2 className="h-4 w-4 shrink-0 text-text-muted" aria-hidden="true" />
            <span className="min-w-0 flex-1 truncate text-sm font-semibold">{p.title}</span>
            <button
              type="button"
              disabled={busy !== null}
              onClick={() => pick(p)}
              className="shrink-0 rounded-lg bg-[#16A34A] px-3 py-1.5 text-xs font-bold text-white disabled:opacity-60"
            >
              {busy === p.id ? "…" : action}
            </button>
          </li>
        ))}
      </ul>
    </div>
  );
}

export function openPropertyPicker(title: string, action: string, onPick: (p: PickedProperty) => Promise<void> | void) {
  modal.custom({ content: <PropertyPicker title={title} action={action} onPick={onPick} /> });
}
