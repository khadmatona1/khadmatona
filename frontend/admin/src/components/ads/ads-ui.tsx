"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import clsx from "clsx";
import { useAuth } from "@/lib/auth-context";
import type { AdsFilters, AdsOptions } from "@/types/ads";

export { dh, exportExcel, exportPdf, useLoader, type ExportColumn } from "@/components/finance/module/finance-ui";

/* ---------- brand ---------- */

export const YELLOW = "#FFC629";
export const META_BLUE = "#0866FF";
export const PLATFORM_COLORS: Record<string, string> = {
  facebook: "#0866FF", instagram: "#E1306C", messenger: "#00B2FF", whatsapp: "#25D366", audience_network: "#7B61FF", threads: "#111111", all: "#8A909B",
  inconnu: "#B8BDC6", non_attribue: "#D5D9DF", website: "#F59E0B",
};
export const PLATFORM_LABELS: Record<string, string> = {
  facebook: "Facebook", instagram: "Instagram", messenger: "Messenger", whatsapp: "WhatsApp", audience_network: "Audience Network", threads: "Threads",
  all: "Toutes", inconnu: "Plateforme inconnue", non_attribue: "Non attribué", website: "Site web",
};
export const SERVICE_LABELS: Record<string, string> = { sale: "Vente", rental: "Location", management: "Gestion locative", short_stay: "Location saisonnière" };
export const ALLOCATION_LABELS: Record<string, string> = { agency: "Agence", property: "Appartement", owner: "Propriétaire (refacturé)", service: "Service immobilier" };
export const OBJECTIVE_LABELS: Record<string, string> = {
  OUTCOME_ENGAGEMENT: "Messages / engagement", OUTCOME_LEADS: "Prospects", OUTCOME_TRAFFIC: "Trafic", OUTCOME_AWARENESS: "Notoriété", OUTCOME_SALES: "Ventes",
  MESSAGES: "Messages", LEAD_GENERATION: "Prospects", LINK_CLICKS: "Trafic", REACH: "Portée",
};

/* ---------- formatting ---------- */

const nf = new Intl.NumberFormat("fr-FR");
export const num = (v: number | null | undefined) => (v === null || v === undefined ? "—" : nf.format(v).replace(/ | /g, " "));
export const pct = (v: number | null | undefined) => (v === null || v === undefined ? "—" : `${v.toLocaleString("fr-FR", { maximumFractionDigits: 2 })} %`);
export const ratio = (v: number | null | undefined) => (v === null || v === undefined ? "—" : `${v.toLocaleString("fr-FR", { maximumFractionDigits: 2 })}×`);
export const money = (cents: number | null | undefined, currency = "DH") => {
  if (cents === null || cents === undefined) return "—";
  return `${(cents / 100).toLocaleString("fr-FR", { maximumFractionDigits: 2 }).replace(/ | /g, " ")} ${currency === "MAD" ? "DH" : currency}`;
};
export const dateTime = (iso: string | null | undefined) =>
  iso ? new Intl.DateTimeFormat("fr-FR", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit", timeZone: "Africa/Casablanca" }).format(new Date(iso)) : "—";
export const dateOnly = (iso: string | null | undefined) =>
  iso ? new Intl.DateTimeFormat("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric", timeZone: "Africa/Casablanca" }).format(new Date(iso)) : "—";
export const minutes = (m: number | null) => (m === null ? "—" : m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, "0")}`);

/* ---------- roles ---------- */

export function useAdsRole() {
  const { user } = useAuth();
  const roles = user?.roles ?? [];
  return {
    user,
    isAdmin: roles.includes("Admin"),
    canManage: roles.includes("Admin") || roles.includes("MediaBuyer"),
    canView: roles.includes("Admin") || roles.includes("MediaBuyer") || roles.includes("Manager"),
  };
}

/* ---------- layout ---------- */

const SECTIONS: [string, string][] = [
  ["/dashboard/ads", "Tableau de bord"],
  ["/dashboard/ads/campaigns", "Campagnes"],
  ["/dashboard/ads/campaigns/new", "Nouvelle campagne"],
  ["/dashboard/ads/creatives", "Creative Performance"],
  ["/dashboard/ads/leads", "Leads & agents"],
  ["/dashboard/ads/connections", "Connexions"],
];

export function AdsShell({ title, subtitle, action, children }: { title: string; subtitle?: ReactNode; action?: ReactNode; children: ReactNode }) {
  const pathname = usePathname();
  const { canManage } = useAdsRole();
  return (
    <div className="-m-4 flex min-h-full flex-col gap-5 bg-[#F4F5F7] p-4 text-[#1A1D23] sm:-m-6 sm:p-6 md:-m-8 md:p-8 dark:bg-transparent dark:text-text">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div className="min-w-0">
          <p className="text-[0.72rem] font-bold tracking-[0.12em] text-[#8A6400] uppercase dark:text-gold-secondary">Khadmatona Group · Ads Manager</p>
          <h1 className="font-display text-2xl font-semibold sm:text-3xl">{title}</h1>
          {subtitle && <p className="mt-1 text-sm text-[#5F6672] dark:text-text-muted">{subtitle}</p>}
        </div>
        {action}
      </div>
      <nav aria-label="Ads Manager" className="-mx-1 flex gap-1 overflow-x-auto px-1">
        {SECTIONS.filter(([href]) => canManage || href !== "/dashboard/ads/campaigns/new").map(([href, label]) => {
          const active = pathname === href;
          return (
            <Link key={href} href={href} aria-current={active ? "page" : undefined}
              className={clsx("shrink-0 rounded-full border px-4 py-2 text-sm font-semibold whitespace-nowrap transition-colors",
                active ? "border-[#FFC629] bg-[#FFF4CC] text-[#1A1D23]" : "border-[#E6E8EC] bg-white text-[#5F6672] hover:text-[#1A1D23] dark:border-border dark:bg-surface dark:text-text-muted")}>
              {label}
            </Link>
          );
        })}
      </nav>
      {children}
    </div>
  );
}

export function Card({ title, action, children, className }: { title?: ReactNode; action?: ReactNode; children: ReactNode; className?: string }) {
  return (
    <section className={clsx("min-w-0 rounded-2xl border border-[#E6E8EC] bg-white p-4 shadow-[0_1px_2px_rgba(16,24,40,.04)] sm:p-5 dark:border-border dark:bg-surface", className)}>
      {(title || action) && (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
          {title && <h2 className="text-base font-semibold">{title}</h2>}
          {action}
        </div>
      )}
      {children}
    </section>
  );
}

export function SourceTag({ source }: { source: "meta" | "crm" }) {
  return source === "meta"
    ? <span className="rounded-full bg-[#E7F0FF] px-2.5 py-1 text-xs font-bold text-[#0753C9]">Source : Meta Ads API</span>
    : <span className="rounded-full bg-[#FFF4CC] px-2.5 py-1 text-xs font-bold text-[#7A5900]">Source : CRM Khadmatona</span>;
}

export function Kpi({ label, value, hint, source }: { label: string; value: string; hint?: string; source: "meta" | "crm" }) {
  return (
    <div className="flex animate-[finance-rise_.5s_ease-out_both] flex-col gap-1 rounded-xl border border-[#E6E8EC] border-t-[3px] bg-white px-4 py-3 dark:border-border dark:bg-surface"
      style={{ borderTopColor: source === "meta" ? META_BLUE : YELLOW }}>
      <span className="text-xs text-[#5F6672] dark:text-text-muted">{label}</span>
      <span className="font-display text-xl font-bold tabular-nums sm:text-2xl">{value}</span>
      {hint && <span className="text-[0.72rem] text-[#5F6672] dark:text-text-muted">{hint}</span>}
    </div>
  );
}

export function Pill({ tone, children }: { tone: "green" | "gray" | "red" | "blue" | "yellow"; children: ReactNode }) {
  const tones = {
    green: "bg-[#E8F5EC] text-[#2E6B3F]", gray: "bg-[#EEF0F3] text-[#3A404B]", red: "bg-[#FDECEA] text-[#B3261E]",
    blue: "bg-[#E7F0FF] text-[#0753C9]", yellow: "bg-[#FFF4CC] text-[#7A5900]",
  };
  return <span className={clsx("inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap", tones[tone])}>{children}</span>;
}

export function deliveryPill(status: string, effective: string | null) {
  if (effective === "DISAPPROVED" || effective === "WITH_ISSUES") return <Pill tone="red">Rejetée</Pill>;
  if (status === "ACTIVE" && effective === "IN_PROCESS") return <Pill tone="blue">En révision</Pill>;
  if (status === "ACTIVE") return <Pill tone="green">Active</Pill>;
  if (status === "ARCHIVED" || status === "DELETED") return <Pill tone="gray">Archivée</Pill>;
  return <Pill tone="gray">En pause</Pill>;
}

export function PrimaryButton({ children, className, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement>) {
  return <button type="button" {...props} className={clsx("inline-flex min-h-10 items-center justify-center gap-2 rounded-xl bg-[#FFC629] px-4 text-sm font-semibold text-[#1A1D23] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50", className)}>{children}</button>;
}

export function GhostButton({ children, className, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement>) {
  return <button type="button" {...props} className={clsx("inline-flex min-h-10 items-center justify-center gap-2 rounded-xl border border-[#DADDE3] bg-white px-4 text-sm font-semibold text-[#1A1D23] hover:bg-[#F8F9FA] disabled:cursor-not-allowed disabled:opacity-50 dark:border-border dark:bg-surface dark:text-text", className)}>{children}</button>;
}

export const inputClass = "min-h-10 w-full rounded-lg border border-[#DADDE3] bg-white px-3 text-sm text-[#1A1D23] dark:border-border dark:bg-surface dark:text-text";

/** Google-Sheets-like table wrapper. */
export function Sheet({ children, minWidth = 900 }: { children: ReactNode; minWidth?: number }) {
  return (
    <div className="overflow-x-auto rounded-xl border border-[#E3E6EA] bg-white dark:border-border dark:bg-surface">
      <table className="w-full border-collapse text-[0.82rem] [&_td]:border [&_td]:border-[#E3E6EA] [&_td]:px-2.5 [&_td]:py-2 [&_td]:whitespace-nowrap [&_th]:border [&_th]:border-[#E3E6EA] [&_th]:bg-[#F8F9FA] [&_th]:px-2.5 [&_th]:py-2 [&_th]:text-start [&_th]:font-semibold [&_th]:whitespace-nowrap [&_tbody_tr:hover]:bg-[#FFFBEA] dark:[&_td]:border-border dark:[&_th]:border-border dark:[&_th]:bg-surface-muted dark:[&_tbody_tr:hover]:bg-surface-muted" style={{ minWidth }}>
        {children}
      </table>
    </div>
  );
}

/* ---------- platform logos (official colors) ---------- */

export function PlatformLogo({ platform, size = 20 }: { platform: string; size?: number }) {
  const common = { width: size, height: size, viewBox: "0 0 24 24", role: "img" as const, "aria-label": PLATFORM_LABELS[platform] ?? platform };
  switch (platform) {
    case "facebook":
      return <svg {...common}><circle cx="12" cy="12" r="12" fill="#0866FF" /><path d="M13.5 19.5v-6h2l.4-2.5h-2.4V9.4c0-.7.3-1.3 1.4-1.3H16V5.9c-.2 0-1-.1-1.9-.1-2 0-3.2 1.2-3.2 3.3V11H8.8v2.5h2.1v6h2.6z" fill="#fff" /></svg>;
    case "instagram":
      return <svg {...common}><defs><linearGradient id="ig-g" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stopColor="#FEDA75" /><stop offset=".35" stopColor="#FA7E1E" /><stop offset=".6" stopColor="#D62976" /><stop offset=".85" stopColor="#962FBF" /><stop offset="1" stopColor="#4F5BD5" /></linearGradient></defs><rect width="24" height="24" rx="6" fill="url(#ig-g)" /><rect x="5.5" y="5.5" width="13" height="13" rx="4" fill="none" stroke="#fff" strokeWidth="1.8" /><circle cx="12" cy="12" r="3.1" fill="none" stroke="#fff" strokeWidth="1.8" /><circle cx="16.3" cy="7.7" r="1" fill="#fff" /></svg>;
    case "messenger":
      return <svg {...common}><defs><linearGradient id="ms-g" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stopColor="#0099FF" /><stop offset=".6" stopColor="#A033FF" /><stop offset="1" stopColor="#FF5280" /></linearGradient></defs><circle cx="12" cy="12" r="12" fill="url(#ms-g)" /><path d="M6.5 14.6l3.2-5 2.6 2 3.4-2-3.2 5-2.6-2z" fill="#fff" /></svg>;
    case "whatsapp":
      return <svg {...common}><circle cx="12" cy="12" r="12" fill="#25D366" /><path d="M12 5.6a6.3 6.3 0 0 0-5.4 9.6l-.8 2.9 3-.8A6.3 6.3 0 1 0 12 5.6zm3.1 8.7c-.1.4-.8.7-1.1.8-.3 0-.6.1-2-.5-1.7-.7-2.7-2.4-2.8-2.5-.1-.1-.7-.9-.7-1.7s.4-1.2.6-1.4c.1-.2.3-.2.4-.2h.3c.1 0 .2 0 .4.3l.6 1.3c0 .1.1.2 0 .3l-.2.3-.3.3c-.1.1-.2.2-.1.4.1.2.5.8 1.1 1.3.7.6 1.3.8 1.5.9.2.1.3.1.4-.1l.5-.7c.1-.2.3-.1.4-.1l1.2.6c.2.1.3.1.3.2 0 0 0 .4-.1.8z" fill="#fff" /></svg>;
    case "meta":
      return <svg {...common}><rect width="24" height="24" rx="6" fill="#E7F0FF" /><path d="M5 14.5c0-3 1.6-5.8 3.6-5.8 2.6 0 4.6 6.1 7 6.1 1.5 0 2.4-1.4 2.4-3 0-1.9-1-3-2.1-3-2.6 0-4.6 6.1-7.2 6.1C6.6 14.9 5 14.6 5 14.5z" fill="none" stroke="#0866FF" strokeWidth="1.9" strokeLinecap="round" /></svg>;
    default:
      return <span aria-hidden="true" className="inline-block rounded-md" style={{ width: size, height: size, background: PLATFORM_COLORS[platform] ?? "#B8BDC6" }} />;
  }
}

/* ---------- filters ---------- */

function iso(d: Date) {
  return d.toISOString().slice(0, 10);
}
function todayUtc() {
  const n = new Date();
  return new Date(Date.UTC(n.getFullYear(), n.getMonth(), n.getDate()));
}
export type Preset = "today" | "7d" | "30d" | "month" | "custom";
export function rangeFor(preset: Exclude<Preset, "custom">): { from: string; to: string } {
  const t = todayUtc();
  const back = (days: number) => { const d = new Date(t); d.setUTCDate(t.getUTCDate() - days); return iso(d); };
  if (preset === "today") return { from: iso(t), to: iso(t) };
  if (preset === "7d") return { from: back(6), to: iso(t) };
  if (preset === "month") return { from: iso(new Date(Date.UTC(t.getUTCFullYear(), t.getUTCMonth(), 1))), to: iso(t) };
  return { from: back(29), to: iso(t) };
}

export function useAdsFilters(initial: Exclude<Preset, "custom"> = "30d") {
  const [preset, setPreset] = useState<Preset>(initial);
  const [filters, setFilters] = useState<AdsFilters>(() => rangeFor(initial));
  return {
    preset, filters,
    choose(p: Preset) { setPreset(p); if (p !== "custom") setFilters((f) => ({ ...f, ...rangeFor(p) })); },
    set(patch: Partial<AdsFilters>) { if (patch.from || patch.to) setPreset("custom"); setFilters((f) => ({ ...f, ...patch })); },
    key: JSON.stringify(filters),
  };
}

const PRESETS: [Preset, string][] = [["today", "Aujourd’hui"], ["7d", "7 jours"], ["30d", "30 jours"], ["month", "Ce mois"], ["custom", "Personnalisé"]];

export function FilterBar({ state, options, show = ["campaign", "account", "platform", "creative", "user", "service"], campaigns = [], creatives = [] }: {
  state: ReturnType<typeof useAdsFilters>;
  options: AdsOptions | null;
  show?: ("campaign" | "account" | "platform" | "creative" | "user" | "service")[];
  campaigns?: { id: number; name: string }[];
  creatives?: { id: number; name: string }[];
}) {
  const f = state.filters;
  const select = (label: string, value: string | undefined, onChange: (v: string) => void, entries: [string, string][]) => (
    <label className="flex min-w-[140px] flex-col gap-0.5 text-[0.7rem] font-medium text-[#5F6672] dark:text-text-muted">
      {label}
      <select value={value ?? ""} onChange={(e) => onChange(e.target.value)} className={clsx(inputClass, "min-h-9 text-[0.82rem]")}>
        <option value="">Tous</option>
        {entries.map(([k, v]) => <option key={k} value={k}>{v}</option>)}
      </select>
    </label>
  );
  return (
    <div className="flex flex-wrap items-end gap-2 rounded-2xl border border-[#E6E8EC] bg-white p-3 dark:border-border dark:bg-surface">
      <div role="group" aria-label="Période" className="flex flex-wrap gap-1 rounded-xl bg-[#F4F5F7] p-1 dark:bg-surface-muted">
        {PRESETS.map(([key, label]) => (
          <button key={key} type="button" onClick={() => state.choose(key)} aria-pressed={state.preset === key}
            className={clsx("min-h-8 rounded-lg px-3 text-[0.8rem] font-semibold", state.preset === key ? "bg-white text-[#1A1D23] shadow-sm dark:bg-surface dark:text-text" : "text-[#5F6672] dark:text-text-muted")}>
            {label}
          </button>
        ))}
      </div>
      {state.preset === "custom" && (
        <div className="flex items-end gap-2">
          <label className="flex flex-col gap-0.5 text-[0.7rem] text-[#5F6672]">Du<input type="date" value={f.from} onChange={(e) => state.set({ from: e.target.value })} className={clsx(inputClass, "min-h-9")} /></label>
          <label className="flex flex-col gap-0.5 text-[0.7rem] text-[#5F6672]">Au<input type="date" value={f.to} onChange={(e) => state.set({ to: e.target.value })} className={clsx(inputClass, "min-h-9")} /></label>
        </div>
      )}
      {show.includes("campaign") && select("Campagne", f.campaign_id, (v) => state.set({ campaign_id: v }), campaigns.map((c) => [String(c.id), c.name]))}
      {show.includes("account") && select("Compte publicitaire", f.account_id, (v) => state.set({ account_id: v }), (options?.accounts ?? []).map((a) => [String(a.id), `${a.name} · ${a.currency}`]))}
      {show.includes("platform") && select("Plateforme", f.platform, (v) => state.set({ platform: v }), ["facebook", "instagram", "messenger", "whatsapp"].map((p) => [p, PLATFORM_LABELS[p]]))}
      {show.includes("creative") && select("Creative", f.ad_id, (v) => state.set({ ad_id: v }), creatives.map((c) => [String(c.id), c.name]))}
      {show.includes("user") && select("Collaborateur", f.user_id, (v) => state.set({ user_id: v }), (options?.users ?? []).map((u) => [String(u.id), u.name]))}
      {show.includes("service") && select("Service", f.service, (v) => state.set({ service: v }), Object.entries(SERVICE_LABELS))}
    </div>
  );
}

/* ---------- charts ---------- */

function useMounted() {
  const [m, setM] = useState(false);
  useEffect(() => { const r = requestAnimationFrame(() => setM(true)); return () => cancelAnimationFrame(r); }, []);
  return m;
}

export function DonutChart({ data, format = num, center, caption, empty = "Aucune donnée sur la période" }: {
  data: { label: string; value: number; color: string }[]; format?: (v: number) => string; center: string; caption: string; empty?: string;
}) {
  const mounted = useMounted();
  const rows = data.filter((d) => d.value > 0);
  const total = rows.reduce((s, d) => s + d.value, 0);
  const C = 2 * Math.PI * 40;
  if (!total) return <p className="py-10 text-center text-sm text-[#5F6672]">{empty}</p>;
  const segments = rows.map((r, i) => ({ ...r, len: (r.value / total) * C, offset: rows.slice(0, i).reduce((sum, x) => sum + (x.value / total) * C, 0) }));
  return (
    <div className="flex flex-wrap items-center gap-5">
      <div className="relative h-[150px] w-[150px] shrink-0">
        <svg viewBox="0 0 100 100" className="h-full w-full -rotate-90" role="img" aria-label={rows.map((r) => `${r.label} ${format(r.value)}`).join(", ")}>
          <circle cx="50" cy="50" r="40" fill="none" stroke="#EEF0F3" strokeWidth="13" />
          {segments.map((r) => (
            <circle key={r.label} cx="50" cy="50" r="40" fill="none" stroke={r.color} strokeWidth="13" strokeDasharray={`${mounted ? Math.max(r.len - 0.6, 0) : 0} ${C}`} strokeDashoffset={-r.offset} style={{ transition: "stroke-dasharray 1s cubic-bezier(.2,.8,.2,1)" }} />
          ))}
        </svg>
        <span className="absolute inset-0 flex flex-col items-center justify-center text-center"><span className="text-base font-bold tabular-nums">{center}</span><span className="text-[0.68rem] text-[#5F6672]">{caption}</span></span>
      </div>
      <ul className="flex min-w-[170px] flex-1 flex-col gap-1.5 text-sm">
        {rows.map((r) => (
          <li key={r.label} className="flex items-center gap-2">
            <span className="h-3 w-3 shrink-0 rounded-[3px]" style={{ background: r.color }} aria-hidden="true" />
            <span className="min-w-0 flex-1 truncate">{r.label} <span className="text-[#5F6672]">({Math.round((r.value / total) * 100)} %)</span></span>
            <span className="font-semibold tabular-nums">{format(r.value)}</span>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** Interactive two-series curve (left axis: spend, right axis: counts) with a hover tooltip. */
export function TrendChart({ rows }: { rows: { date: string; spend_mad_cents: number; prospects: number; qualified: number }[] }) {
  const [hover, setHover] = useState<number | null>(null);
  const W = 720, H = 220, P = 10;
  if (rows.length === 0) return <p className="py-10 text-center text-sm text-[#5F6672]">Aucune donnée</p>;
  const maxS = Math.max(1, ...rows.map((r) => r.spend_mad_cents));
  const maxC = Math.max(1, ...rows.map((r) => Math.max(r.prospects, r.qualified)));
  const x = (i: number) => P + (rows.length === 1 ? (W - 2 * P) / 2 : (i * (W - 2 * P)) / (rows.length - 1));
  const yS = (v: number) => H - P - (v / maxS) * (H - 2 * P);
  const yC = (v: number) => H - P - (v / maxC) * (H - 2 * P);
  const line = (fn: (r: (typeof rows)[number]) => number) => rows.map((r, i) => `${x(i)},${fn(r)}`).join(" ");
  const h = hover !== null ? rows[hover] : null;
  return (
    <div className="relative">
      <svg viewBox={`0 0 ${W} ${H}`} className="h-[220px] w-full" role="img" aria-label="Évolution de la dépense et des prospects"
        onMouseLeave={() => setHover(null)}
        onMouseMove={(e) => { const box = e.currentTarget.getBoundingClientRect(); const rel = ((e.clientX - box.left) / box.width) * W; setHover(Math.max(0, Math.min(rows.length - 1, Math.round(((rel - P) / (W - 2 * P)) * (rows.length - 1))))); }}>
        {[0.25, 0.5, 0.75, 1].map((t) => <line key={t} x1={0} x2={W} y1={H - P - t * (H - 2 * P)} y2={H - P - t * (H - 2 * P)} stroke="#EEF0F3" />)}
        <polyline points={line((r) => yS(r.spend_mad_cents))} fill="none" stroke={META_BLUE} strokeWidth={2.5} strokeLinejoin="round" className="animate-[ads-draw_1.4s_ease-out_both]" pathLength={1} strokeDasharray={1} />
        <polyline points={line((r) => yC(r.prospects))} fill="none" stroke="#9AA1AD" strokeWidth={2} strokeDasharray="4 4" strokeLinejoin="round" />
        <polyline points={line((r) => yC(r.qualified))} fill="none" stroke="#E0A800" strokeWidth={2.5} strokeLinejoin="round" />
        {hover !== null && <line x1={x(hover)} x2={x(hover)} y1={P} y2={H - P} stroke="#C9CDD4" />}
        {hover !== null && h && <circle cx={x(hover)} cy={yS(h.spend_mad_cents)} r={4} fill="#fff" stroke={META_BLUE} strokeWidth={2} />}
        {hover !== null && h && <circle cx={x(hover)} cy={yC(h.qualified)} r={4} fill="#fff" stroke="#E0A800" strokeWidth={2} />}
      </svg>
      {h && hover !== null && (
        <div className="pointer-events-none absolute top-1 rounded-lg border border-[#E6E8EC] bg-white px-3 py-2 text-xs shadow-md" style={{ left: `min(calc(${(x(hover) / W) * 100}% + 8px), calc(100% - 170px))` }}>
          <p className="font-semibold">{dateOnly(`${h.date}T12:00:00Z`)}</p>
          <p className="text-[#0753C9]">Dépense : {money(h.spend_mad_cents)}</p>
          <p className="text-[#5F6672]">Prospects : {h.prospects}</p>
          <p className="text-[#7A5900]">Qualifiés : {h.qualified}</p>
        </div>
      )}
      <div className="mt-2 flex flex-wrap gap-4 text-xs text-[#5F6672]">
        <span className="flex items-center gap-1.5"><span className="h-[3px] w-4" style={{ background: META_BLUE }} />Dépense (Meta)</span>
        <span className="flex items-center gap-1.5"><span className="h-[3px] w-4 bg-[#9AA1AD]" />Prospects (CRM)</span>
        <span className="flex items-center gap-1.5"><span className="h-[3px] w-4 bg-[#E0A800]" />Leads qualifiés (CRM)</span>
      </div>
    </div>
  );
}

export function Funnel({ stages }: { stages: { key: string; label: string; count: number; rate: number | null; cost_cents: number | null }[] }) {
  const mounted = useMounted();
  const max = Math.max(1, ...stages.map((s) => s.count));
  return (
    <ol className="flex flex-col gap-2">
      {stages.map((s, i) => (
        <li key={s.key} className="grid grid-cols-[minmax(110px,150px)_1fr] items-center gap-3 text-sm sm:grid-cols-[150px_1fr_170px]">
          <span className="text-[#3A404B] dark:text-text-muted">{s.label}</span>
          <div className="h-8 overflow-hidden rounded-lg bg-[#F4F5F7] dark:bg-surface-muted">
            <div className="flex h-full items-center rounded-lg px-2.5 font-bold text-[#1A1D23]" style={{ width: mounted ? `${Math.max(6, (s.count / max) * 100)}%` : 0, background: i === 0 ? "#CFE0FF" : i === 1 ? "#E1E9F7" : "#FFD95C", transition: "width .9s ease-out" }}>
              {num(s.count)}
            </div>
          </div>
          <span className="col-span-2 text-end text-xs text-[#5F6672] sm:col-span-1">{s.rate !== null ? `${pct(s.rate)} · ` : ""}{s.cost_cents !== null ? `${money(s.cost_cents)} / unité` : "—"}</span>
        </li>
      ))}
    </ol>
  );
}

export function ErrorNote({ message }: { message: string }) {
  return message ? <p role="alert" className="rounded-xl border border-[#F3C5C1] bg-[#FDECEA] p-3 text-sm text-[#B3261E]">{message}</p> : null;
}

export function NotConnected() {
  return (
    <Card>
      <div className="flex flex-wrap items-center gap-4">
        <PlatformLogo platform="meta" size={44} />
        <div className="min-w-0 flex-1">
          <p className="font-semibold">Meta Ads n’est pas encore connecté</p>
          <p className="text-sm text-[#5F6672]">Les chiffres affichés ici viennent uniquement de Meta et du CRM : sans connexion, il n’y a pas encore de données publicitaires.</p>
        </div>
        <Link href="/dashboard/ads/connections" className="inline-flex min-h-10 items-center rounded-xl bg-[#FFC629] px-4 text-sm font-semibold text-[#1A1D23]">Connecter Meta</Link>
      </div>
    </Card>
  );
}
