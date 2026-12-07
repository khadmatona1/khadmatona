"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useMemo, useState, type ReactNode } from "react";
import clsx from "clsx";
import ExcelJS from "exceljs";
import { useAuth } from "@/lib/auth-context";
import type { AdvanceType, ChargedParty, ContractType, FundingSource, OperationStatus, PaymentMethod, Period } from "@/types/finance-module";

/* ---------- formatting ---------- */

const amountFormatter = new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 2 });

/** Cents -> "8 000 DH" (French grouping, decimals only when needed). */
export function dh(cents: number | null | undefined): string {
  const value = (cents ?? 0) / 100;
  return `${amountFormatter.format(value).replace(/ | /g, " ")} DH`;
}

export function percent(value: number | null | undefined, digits = 1): string {
  if (value === null || value === undefined) return "—";
  return `${value.toLocaleString("fr-FR", { maximumFractionDigits: digits })} %`;
}

export function day(value: string): string {
  return new Intl.DateTimeFormat("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric", timeZone: "UTC" }).format(new Date(`${value}T12:00:00Z`));
}

export function monthLabel(value: string): string {
  return new Intl.DateTimeFormat("fr-FR", { month: "short", year: "2-digit", timeZone: "UTC" }).format(new Date(`${value}-15T12:00:00Z`));
}

export const LABELS = {
  scope: { general: "Agence (général)", property: "Appartement" },
  contract: { management: "Gestion locative", lease: "Location", sublease: "Sous-location", other: "Autre contrat" } satisfies Record<ContractType, string>,
  funding: { advance: "Avance", personal: "Fonds personnels", agency: "Compte agence" } satisfies Record<FundingSource, string>,
  party: { agency: "Agence", owner: "Propriétaire", tenant: "Locataire" } satisfies Record<ChargedParty, string>,
  method: { cash: "Espèces", transfer: "Virement", card: "Carte bancaire", other: "Autre" } satisfies Record<PaymentMethod, string>,
  status: { pending: "En attente", validated: "Validée", rejected: "Rejetée" } satisfies Record<OperationStatus, string>,
  advance: { advance: "Avance", return: "Restitution", reimbursement: "Remboursement" } satisfies Record<AdvanceType, string>,
};

/* ---------- colors ---------- */

export type Tone = "green" | "amber" | "red" | "blue" | "gray" | "gold" | "purple";

const TONE_PILL: Record<Tone, string> = {
  green: "bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 ring-emerald-500/30",
  amber: "bg-amber-400/20 text-amber-800 dark:text-amber-300 ring-amber-500/30",
  red: "bg-red-500/15 text-red-700 dark:text-red-400 ring-red-500/30",
  blue: "bg-sky-500/15 text-sky-800 dark:text-sky-300 ring-sky-500/30",
  gray: "bg-surface-muted text-text-muted ring-border",
  gold: "bg-gold-primary/15 text-gold-primary ring-gold-primary/30",
  purple: "bg-violet-500/15 text-violet-800 dark:text-violet-300 ring-violet-500/30",
};

export const TONE_TEXT: Record<Tone, string> = {
  green: "text-emerald-600 dark:text-emerald-400",
  amber: "text-amber-600 dark:text-amber-400",
  red: "text-red-600 dark:text-red-400",
  blue: "text-sky-700 dark:text-sky-400",
  gray: "text-text-muted",
  gold: "text-gold-primary",
  purple: "text-violet-700 dark:text-violet-400",
};

/** Vivid chart palette: gold first (brand), then clearly distinct hues. */
export const CHART_COLORS = ["#c9952f", "#10b981", "#3b82f6", "#f59e0b", "#ef4444", "#8b5cf6", "#14b8a6", "#ec4899", "#64748b", "#84cc16"];

export function Pill({ tone, children, className }: { tone: Tone; children: ReactNode; className?: string }) {
  return <span className={clsx("inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[0.72rem] font-semibold whitespace-nowrap ring-1 ring-inset", TONE_PILL[tone], className)}>{children}</span>;
}

export const statusTone = (status: OperationStatus): Tone => (status === "validated" ? "green" : status === "pending" ? "amber" : "red");
export const partyTone = (party: ChargedParty): Tone => (party === "agency" ? "gray" : party === "owner" ? "blue" : "purple");
export const signTone = (value: number): Tone => (value > 0 ? "green" : value < 0 ? "red" : "gray");
export const marginTone = (margin: number | null): Tone => (margin === null ? "gray" : margin >= 30 ? "green" : margin >= 10 ? "amber" : "red");

/* ---------- period ---------- */

export type PeriodPreset = "day" | "week" | "month" | "year" | "custom";

function iso(date: Date): string {
  return date.toISOString().slice(0, 10);
}

export function todayIso(): string {
  // Business timezone is Africa/Casablanca (UTC+0/+1): the local calendar day is what users expect.
  const now = new Date();
  return iso(new Date(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate())));
}

export function presetRange(preset: Exclude<PeriodPreset, "custom">, anchor = todayIso()): Period {
  const date = new Date(`${anchor}T00:00:00Z`);
  if (preset === "day") return { from: anchor, to: anchor };
  if (preset === "week") {
    const start = new Date(date);
    start.setUTCDate(date.getUTCDate() - ((date.getUTCDay() + 6) % 7));
    const end = new Date(start);
    end.setUTCDate(start.getUTCDate() + 6);
    return { from: iso(start), to: iso(end) };
  }
  if (preset === "month") {
    return { from: iso(new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), 1))), to: iso(new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + 1, 0))) };
  }
  return { from: `${date.getUTCFullYear()}-01-01`, to: `${date.getUTCFullYear()}-12-31` };
}

export function usePeriod(initial: Exclude<PeriodPreset, "custom"> = "month") {
  const [preset, setPreset] = useState<PeriodPreset>(initial);
  const [period, setPeriod] = useState<Period>(() => presetRange(initial));
  return {
    preset,
    period,
    choose(next: PeriodPreset) {
      setPreset(next);
      if (next !== "custom") setPeriod(presetRange(next));
    },
    setCustom(next: Period) {
      setPreset("custom");
      if (next.from && next.to && next.from <= next.to) setPeriod(next);
    },
  };
}

export function PeriodBar({ state }: { state: ReturnType<typeof usePeriod> }) {
  const presets: [PeriodPreset, string][] = [["day", "Jour"], ["week", "Semaine"], ["month", "Mois"], ["year", "Année"], ["custom", "Personnalisé"]];
  const [draft, setDraft] = useState(state.period);
  return (
    <div className="flex flex-wrap items-center gap-2">
      <div role="group" aria-label="Période" className="flex flex-wrap rounded-full border border-border bg-surface p-1">
        {presets.map(([key, label]) => (
          <button key={key} type="button" onClick={() => { if (key === "custom") setDraft(state.period); state.choose(key); }} aria-pressed={state.preset === key}
            className={clsx("min-h-9 rounded-full px-3.5 text-[0.82rem] font-semibold transition-colors", state.preset === key ? "bg-ink text-gold-secondary" : "text-text-muted hover:text-text")}>
            {label}
          </button>
        ))}
      </div>
      {state.preset === "custom" ? (
        <div className="flex flex-wrap items-center gap-2 text-sm">
          <label className="sr-only" htmlFor="period-from">Du</label>
          <input id="period-from" type="date" value={draft.from} onChange={(e) => { const next = { ...draft, from: e.target.value }; setDraft(next); state.setCustom(next); }} className="min-h-10 rounded-md border border-border-strong bg-surface px-3 text-text" />
          <span className="text-text-muted">→</span>
          <label className="sr-only" htmlFor="period-to">Au</label>
          <input id="period-to" type="date" value={draft.to} onChange={(e) => { const next = { ...draft, to: e.target.value }; setDraft(next); state.setCustom(next); }} className="min-h-10 rounded-md border border-border-strong bg-surface px-3 text-text" />
        </div>
      ) : (
        <span className="rounded-full border border-border bg-surface px-3.5 py-2 text-[0.82rem] text-text-muted">{day(state.period.from)}{state.period.from !== state.period.to ? ` → ${day(state.period.to)}` : ""}</span>
      )}
    </div>
  );
}

/* ---------- layout ---------- */

export function useFinanceRole() {
  const { user } = useAuth();
  const roles = user?.roles ?? [];
  const canManage = roles.includes("Admin") || roles.includes("Manager");
  return { user, canManage, isAdmin: roles.includes("Admin") };
}

export function FinanceShell({ title, subtitle, action, children }: { title: string; subtitle: string; action?: ReactNode; children: ReactNode }) {
  const pathname = usePathname();
  const { canManage, isAdmin } = useFinanceRole();
  const sections = canManage
    ? [
        ["/dashboard/finance", "Tableau financier"],
        ["/dashboard/finance/depenses", "Dépenses & Charges"],
        ["/dashboard/finance/avances", "Avances & Remboursements"],
        ["/dashboard/finance/rentabilite", "Rentabilité par bien"],
        ["/dashboard/finance/releves", "Relevés propriétaires"],
        ...(isAdmin ? [["/dashboard/finance/categories", "Catégories"], ["/dashboard/finance/honoraires", "Honoraires & commissions"]] : []),
      ]
    : [["/dashboard/finance/mon-espace", "Mon espace"], ["/dashboard/finance/depenses", "Mes dépenses"], ["/dashboard/finance/avances", "Mes avances"]];
  return (
    <div className="flex flex-col gap-6">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <p className="text-[0.7rem] font-bold tracking-wide text-gold-primary uppercase">Finance</p>
          <h1 className="font-display text-2xl font-semibold text-text sm:text-3xl">{title}</h1>
          <p className="mt-1 text-sm text-text-muted">{subtitle}</p>
        </div>
        {action}
      </div>
      <nav className="-mx-1 flex gap-1 overflow-x-auto border-b border-border px-1" aria-label="Finance">
        {sections.map(([href, label]) => {
          const active = pathname === href;
          return (
            <Link key={href} href={href} aria-current={active ? "page" : undefined}
              className={clsx("-mb-px shrink-0 border-b-2 px-3 py-2 text-sm font-semibold whitespace-nowrap transition-colors", active ? "border-gold-primary text-gold-primary" : "border-transparent text-text-muted hover:text-text")}>
              {label}
            </Link>
          );
        })}
      </nav>
      {children}
    </div>
  );
}

export function Panel({ title, action, children, className }: { title?: string; action?: ReactNode; children: ReactNode; className?: string }) {
  return (
    <section className={clsx("min-w-0 rounded-2xl border border-border bg-surface p-4 shadow-sm sm:p-6", className)}>
      {(title || action) && (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
          {title && <h2 className="font-display text-lg font-semibold text-text sm:text-xl">{title}</h2>}
          {action}
        </div>
      )}
      {children}
    </section>
  );
}

export function Kpi({ label, value, hint, tone = "gray", dark = false, delay = 0 }: { label: string; value: string; hint?: string; tone?: Tone; dark?: boolean; delay?: number }) {
  return (
    <div style={{ animationDelay: `${delay}ms` }}
      className={clsx("flex animate-[finance-rise_.6s_ease-out_both] flex-col gap-1.5 rounded-2xl border p-4 shadow-sm", dark ? "border-ink bg-ink" : "border-border bg-surface")}>
      <span className={clsx("text-[0.78rem] font-medium", dark ? "text-white/75" : "text-text-muted")}>{label}</span>
      <span className={clsx("font-mono text-2xl font-bold tracking-tight tabular-nums", dark ? "text-gold-secondary" : tone === "gray" ? "text-text" : TONE_TEXT[tone])}>{value}</span>
      {hint && <span className={clsx("text-[0.75rem]", dark ? "text-white/65" : "text-text-muted")}>{hint}</span>}
    </div>
  );
}

/* ---------- charts ---------- */

const RADIUS = 40;
const CIRC = 2 * Math.PI * RADIUS;

function useMounted(): boolean {
  const [mounted, setMounted] = useState(false);
  useEffect(() => {
    const frame = requestAnimationFrame(() => setMounted(true));
    return () => cancelAnimationFrame(frame);
  }, []);
  return mounted;
}

/** One animated ring (e.g. % of advances consumed). */
export function Ring({ percent: value, size = 128, color, label, caption }: { percent: number | null; size?: number; color: string; label: string; caption: string }) {
  const mounted = useMounted();
  const fill = value === null ? 0 : Math.min(Math.max(value, 0), 100);
  return (
    <div className="relative shrink-0" style={{ width: size, height: size }}>
      <svg viewBox="0 0 100 100" width={size} height={size} aria-hidden="true" className="-rotate-90">
        <circle cx="50" cy="50" r={RADIUS} fill="none" stroke="var(--color-surface-sunken)" strokeWidth="11" />
        <circle cx="50" cy="50" r={RADIUS} fill="none" stroke={color} strokeWidth="11" strokeLinecap="round"
          strokeDasharray={CIRC} strokeDashoffset={mounted ? CIRC * (1 - fill / 100) : CIRC}
          style={{ transition: "stroke-dashoffset 1.1s cubic-bezier(.2,.8,.2,1)" }} />
      </svg>
      <span className="absolute inset-0 flex flex-col items-center justify-center text-center">
        <span className="font-mono text-xl font-bold text-text tabular-nums">{label}</span>
        <span className="text-[0.68rem] text-text-muted">{caption}</span>
      </span>
    </div>
  );
}

/** Animated donut with a legend (labels, %, amounts). */
export function Donut({ data, centerLabel, centerCaption, size = 180, empty = "Aucune donnée sur la période" }: { data: { label: string; value: number; color?: string }[]; centerLabel: string; centerCaption: string; size?: number; empty?: string }) {
  const mounted = useMounted();
  const rows = data.filter((d) => d.value > 0).map((d, i) => ({ ...d, color: d.color ?? CHART_COLORS[i % CHART_COLORS.length] }));
  const total = rows.reduce((s, d) => s + d.value, 0);
  const lengths = rows.map((d) => (total ? (d.value / total) * CIRC : 0));
  const segments = rows.map((d, i) => ({ ...d, length: lengths[i], offset: -lengths.slice(0, i).reduce((sum, l) => sum + l, 0) }));
  if (!total) return <p className="py-10 text-center text-sm text-text-muted">{empty}</p>;
  return (
    <div className="flex flex-wrap items-center gap-6">
      <div className="relative shrink-0" style={{ width: size, height: size }}>
        <svg viewBox="0 0 100 100" width={size} height={size} role="img" aria-label={rows.map((r) => `${r.label} ${dh(r.value)}`).join(", ")} className="-rotate-90">
          <circle cx="50" cy="50" r={RADIUS} fill="none" stroke="var(--color-surface-sunken)" strokeWidth="13" />
          {segments.map((s) => (
            <circle key={s.label} cx="50" cy="50" r={RADIUS} fill="none" stroke={s.color} strokeWidth="13"
              strokeDasharray={`${mounted ? Math.max(s.length - 0.6, 0) : 0} ${CIRC}`} strokeDashoffset={s.offset}
              style={{ transition: "stroke-dasharray 1s cubic-bezier(.2,.8,.2,1)" }} />
          ))}
        </svg>
        <span className="absolute inset-0 flex flex-col items-center justify-center text-center">
          <span className="font-mono text-base font-bold text-text tabular-nums">{centerLabel}</span>
          <span className="text-[0.7rem] text-text-muted">{centerCaption}</span>
        </span>
      </div>
      <ul className="flex min-w-[180px] flex-1 flex-col gap-2 text-sm">
        {rows.map((r) => (
          <li key={r.label} className="flex items-center gap-2">
            <span className="h-3 w-3 shrink-0 rounded-[3px]" style={{ backgroundColor: r.color }} aria-hidden="true" />
            <span className="min-w-0 flex-1 truncate text-text">{r.label} <span className="text-text-muted">({Math.round((r.value / total) * 100)} %)</span></span>
            <span className="font-mono font-semibold text-text tabular-nums">{dh(r.value)}</span>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** Vertical bars per month; stacked series supported, negatives shown in red. */
export function MonthBars<T extends { month: string }>({ data: rows, series }: { data: T[]; series: { key: string; label: string; color: string }[] }) {
  const mounted = useMounted();
  const data = rows as unknown as ({ month: string } & Record<string, number | string>)[];
  const totals = data.map((d) => series.reduce((s, x) => s + Math.max(0, Number(d[x.key]) || 0), 0));
  const max = Math.max(1, ...totals, ...data.map((d) => Math.abs(Math.min(0, ...series.map((x) => Number(d[x.key]) || 0)))));
  return (
    <div className="flex flex-col gap-3">
      <div className="flex h-44 items-end gap-1.5 sm:gap-2.5">
        {data.map((d) => {
          const negative = series.reduce((s, x) => s + Math.min(0, Number(d[x.key]) || 0), 0);
          return (
            <div key={d.month} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-1" title={`${monthLabel(d.month)} : ${series.map((x) => `${x.label} ${dh(Number(d[x.key]) || 0)}`).join(" · ")}`}>
              <div className="flex w-full max-w-10 flex-col-reverse overflow-hidden rounded-t-md">
                {negative < 0 ? (
                  <div className="w-full bg-red-500" style={{ height: mounted ? `${(Math.abs(negative) / max) * 150}px` : 0, transition: "height .9s ease-out" }} />
                ) : series.map((x) => (
                  <div key={x.key} className="w-full" style={{ backgroundColor: x.color, height: mounted ? `${(Math.max(0, Number(d[x.key]) || 0) / max) * 150}px` : 0, transition: "height .9s ease-out" }} />
                ))}
              </div>
              <span className="truncate text-[0.66rem] text-text-muted">{monthLabel(d.month)}</span>
            </div>
          );
        })}
      </div>
      <div className="flex flex-wrap gap-4 text-xs text-text-muted">
        {series.map((x) => <span key={x.key} className="flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-sm" style={{ backgroundColor: x.color }} />{x.label}</span>)}
        <span className="flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-sm bg-red-500" />Négatif</span>
      </div>
    </div>
  );
}

/** Horizontal bars, for rankings. */
export function HBars({ data, color = "#c9952f" }: { data: { label: string; value: number }[]; color?: string }) {
  const mounted = useMounted();
  const max = Math.max(1, ...data.map((d) => Math.abs(d.value)));
  if (!data.length) return <p className="py-10 text-center text-sm text-text-muted">Aucune donnée sur la période</p>;
  return (
    <ul className="flex flex-col gap-3">
      {data.map((d, i) => (
        <li key={`${d.label}-${i}`} className="flex flex-col gap-1">
          <div className="flex justify-between gap-3 text-sm"><span className="truncate text-text">{d.label}</span><span className={clsx("font-mono font-semibold tabular-nums", d.value < 0 ? TONE_TEXT.red : "text-text")}>{dh(d.value)}</span></div>
          <div className="h-2.5 overflow-hidden rounded-full bg-surface-sunken">
            <div className="h-full rounded-full" style={{ width: mounted ? `${(Math.abs(d.value) / max) * 100}%` : 0, backgroundColor: d.value < 0 ? "#ef4444" : (CHART_COLORS[i % CHART_COLORS.length] ?? color), transition: "width .9s ease-out" }} />
          </div>
        </li>
      ))}
    </ul>
  );
}

/* ---------- exports ---------- */

export interface ExportColumn<T> {
  header: string;
  value: (row: T) => string | number;
  width?: number;
}

export async function exportExcel<T>(filename: string, sheetName: string, columns: ExportColumn<T>[], rows: T[]): Promise<void> {
  const workbook = new ExcelJS.Workbook();
  const sheet = workbook.addWorksheet(sheetName.slice(0, 31));
  sheet.columns = columns.map((c, i) => ({ header: c.header, key: `c${i}`, width: c.width ?? 18 }));
  sheet.getRow(1).font = { bold: true, color: { argb: "FFFFFFFF" } };
  sheet.getRow(1).fill = { type: "pattern", pattern: "solid", fgColor: { argb: "FF111111" } };
  for (const row of rows) sheet.addRow(Object.fromEntries(columns.map((c, i) => [`c${i}`, c.value(row)])));
  const buffer = await workbook.xlsx.writeBuffer();
  const url = URL.createObjectURL(new Blob([buffer], { type: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" }));
  const link = document.createElement("a");
  link.href = url;
  link.download = filename;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

const escapeHtml = (value: string) => value.replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c] ?? c);

/** Opens a print-ready page (Save as PDF from the print dialog). */
export function exportPdf<T>(title: string, subtitle: string, columns: ExportColumn<T>[], rows: T[], summary: [string, string][] = []): void {
  const win = window.open("", "_blank", "noopener=no,width=1100,height=800");
  if (!win) return;
  const head = columns.map((c) => `<th>${escapeHtml(c.header)}</th>`).join("");
  const body = rows.map((r) => `<tr>${columns.map((c) => `<td>${escapeHtml(String(c.value(r)))}</td>`).join("")}</tr>`).join("");
  const sum = summary.map(([k, v]) => `<tr><th>${escapeHtml(k)}</th><td>${escapeHtml(v)}</td></tr>`).join("");
  win.document.write(`<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>${escapeHtml(title)}</title><style>
    body{font-family:Inter,Arial,sans-serif;color:#111;margin:28px}h1{font-size:20px;margin:0}p{color:#5b5750;margin:4px 0 18px}
    .brand{color:#b58125;font-weight:700;letter-spacing:2px;font-size:11px}table{width:100%;border-collapse:collapse;font-size:11px}
    th{background:#111;color:#fff;text-align:left;padding:7px}td{padding:6px 7px;border-bottom:1px solid #e7e2d6}
    .sum{width:auto;margin-top:18px;font-size:12px}.sum th{background:#f8f8f8;color:#111}@page{size:landscape;margin:12mm}
  </style></head><body><div class="brand">KHADMATONA GROUP</div><h1>${escapeHtml(title)}</h1><p>${escapeHtml(subtitle)}</p>
  <table><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table>${sum ? `<table class="sum">${sum}</table>` : ""}
  <script>window.onload=()=>{window.print()}</script></body></html>`);
  win.document.close();
}

export function useDebounced<T>(value: T, ms = 300): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), ms);
    return () => clearTimeout(timer);
  }, [value, ms]);
  return debounced;
}

/** Load-on-key helper: returns data for the latest key, ignoring stale responses. */
export function useLoader<T>(key: string, load: () => Promise<T>) {
  const [state, setState] = useState<{ key: string; data: T | null; error: string }>({ key: "", data: null, error: "" });
  const [version, setVersion] = useState(0);
  const fullKey = `${key}#${version}`;
  useEffect(() => {
    let cancelled = false;
    load().then((data) => { if (!cancelled) setState({ key: fullKey, data, error: "" }); })
      .catch((error: unknown) => { if (!cancelled) setState({ key: fullKey, data: null, error: error instanceof Error ? error.message : "Erreur de chargement" }); });
    return () => { cancelled = true; };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- `load` is re-created each render; `fullKey` captures its inputs
  }, [fullKey]);
  return useMemo(() => ({
    data: state.key === fullKey ? state.data : state.data,
    loading: state.key !== fullKey,
    error: state.key === fullKey ? state.error : "",
    reload: () => setVersion((v) => v + 1),
  }), [state, fullKey]);
}
