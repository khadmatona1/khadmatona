"use client";

import clsx from "clsx";
import { useEffect, useState } from "react";
import { getCollaborator } from "@/lib/finance-module";
import type { CollaboratorBalance, CollaboratorTransaction, Period } from "@/types/finance-module";
import { LABELS, Pill, Ring, TONE_TEXT, day, dh, signTone, statusTone } from "./finance-ui";

function initials(name: string): string {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((part) => part[0]?.toUpperCase()).join("") || "?";
}

export function CollaboratorCard({ row, selected, onSelect, delay = 0 }: { row: CollaboratorBalance; selected?: boolean; onSelect?: () => void; delay?: number }) {
  const pct = row.consumed_percent;
  const ringColor = row.overrun ? "#ef4444" : pct !== null && pct >= 90 ? "#f59e0b" : "#c9952f";
  const badge = pct === null && row.available === 0
    ? <Pill tone="blue">Sans avance</Pill>
    : row.overrun ? <Pill tone="red">Dépassement {dh(-row.available)}</Pill>
      : row.to_reimburse > 0 ? <Pill tone="amber">À rembourser {dh(row.to_reimburse)}</Pill>
        : pct !== null && pct >= 100 ? <Pill tone="amber">Avance épuisée</Pill>
          : <Pill tone="green">Solde OK</Pill>;
  const lines: [string, string, string?][] = [
    ["Solde initial", dh(row.initial_balance)],
    ["Avances reçues", dh(row.advances_received)],
    ["Dépensé (avances)", dh(row.spent_from_advances)],
    ["Disponible", dh(row.available), row.available < 0 ? TONE_TEXT.red : row.available > 0 ? TONE_TEXT.green : undefined],
    ["Fonds personnels", dh(row.personal_expenses)],
    ["À rembourser", dh(row.to_reimburse), row.to_reimburse > 0 ? TONE_TEXT.amber : undefined],
  ];
  return (
    <button type="button" onClick={onSelect} aria-pressed={selected} style={{ animationDelay: `${delay}ms` }}
      className={clsx("flex animate-[finance-rise_.6s_ease-out_both] flex-col gap-4 rounded-2xl border-[1.5px] bg-surface p-4 text-start shadow-sm transition-[border-color,box-shadow] hover:border-gold-primary hover:shadow-gold",
        selected ? "border-gold-primary shadow-gold" : "border-border")}>
      <div className="flex w-full items-center gap-3">
        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-ink text-sm font-bold text-gold-secondary">{initials(row.name)}</span>
        <span className="flex min-w-0 flex-col">
          <span className="truncate font-semibold text-text">{row.name}</span>
          <span className="text-xs text-text-muted">{row.role === "Admin" ? "Administrateur" : row.role === "Manager" ? "Manager" : "Agent commercial"}</span>
        </span>
      </div>
      <div className="self-center">
        <Ring percent={pct} color={ringColor} label={pct === null ? "—" : `${Math.round(pct)} %`} caption={pct === null ? "aucune avance" : "consommé"} />
      </div>
      <dl className="grid w-full grid-cols-[1fr_auto] gap-x-3 gap-y-1.5 text-[0.8rem]">
        {lines.map(([label, value, tone]) => (
          <div key={label} className="contents">
            <dt className="text-text-muted">{label}</dt>
            <dd className={clsx("text-end font-mono font-semibold tabular-nums", tone ?? "text-text")}>{value}</dd>
          </div>
        ))}
      </dl>
      <div>{badge}</div>
    </button>
  );
}

export function CollaboratorDetail({ id, name, period }: { id: number; name: string; period: Period }) {
  const [state, setState] = useState<{ key: string; rows: CollaboratorTransaction[]; balance: CollaboratorBalance | null; error: string }>({ key: "", rows: [], balance: null, error: "" });
  const key = `${id}|${period.from}|${period.to}`;
  useEffect(() => {
    let cancelled = false;
    getCollaborator(id, period)
      .then((data) => { if (!cancelled) setState({ key, rows: data.transactions, balance: data.balance, error: "" }); })
      .catch((error: unknown) => { if (!cancelled) setState({ key, rows: [], balance: null, error: error instanceof Error ? error.message : "Erreur" }); });
    return () => { cancelled = true; };
  }, [id, period, key]);
  const loading = state.key !== key;
  return (
    <div className="animate-[finance-rise_.5s_ease-out_both] overflow-hidden rounded-2xl border border-gold-primary">
      <div className="flex flex-wrap items-center justify-between gap-2 bg-ink px-4 py-3 text-white">
        <span className="font-semibold">Transactions de {name}</span>
        {state.balance && <span className="text-sm text-gold-secondary">Avances {dh(state.balance.advances_received)} · Dépensé {dh(state.balance.spent_from_advances)} · Solde {dh(state.balance.available)}</span>}
      </div>
      {loading ? <p className="p-6 text-sm text-text-muted">Chargement…</p> : state.error ? <p className="p-6 text-sm text-error">{state.error}</p> : !state.rows.length ? (
        <p className="p-6 text-sm text-text-muted">Aucune opération sur la période.</p>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[640px] text-sm">
            <thead><tr className="bg-surface-muted text-start text-xs text-text-muted"><th className="px-4 py-2 text-start">Date</th><th className="px-4 py-2 text-start">Opération</th><th className="px-4 py-2 text-start">Détail</th><th className="px-4 py-2 text-start">Source</th><th className="px-4 py-2 text-start">Statut</th><th className="px-4 py-2 text-end">Montant</th></tr></thead>
            <tbody>
              {state.rows.map((row, i) => (
                <tr key={`${row.reference}-${i}`} className="border-t border-border">
                  <td className="px-4 py-2 whitespace-nowrap">{day(row.date)}</td>
                  <td className="px-4 py-2"><Pill tone={row.kind === "expense" ? "gray" : row.amount > 0 ? "green" : "blue"}>{row.kind === "expense" ? "Dépense" : LABELS.advance[row.kind]}</Pill></td>
                  <td className="px-4 py-2"><span className="text-text">{row.label}</span>{row.detail && <span className="block text-xs text-text-muted">{row.detail}</span>}</td>
                  <td className="px-4 py-2 text-text-muted">{row.source ? LABELS.funding[row.source] : "—"}</td>
                  <td className="px-4 py-2"><Pill tone={statusTone(row.status)}>{LABELS.status[row.status]}</Pill></td>
                  <td className={clsx("px-4 py-2 text-end font-mono font-semibold tabular-nums", TONE_TEXT[signTone(row.amount)])}>{row.amount > 0 ? "+ " : ""}{dh(row.amount)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
