"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import clsx from "clsx";
import { CirclePlus, FlaskConical, LayoutGrid, Link2, Megaphone, PhoneCall, Users, type LucideIcon } from "lucide-react";
import { modal } from "@/lib/modal";
import { useAuth } from "@/lib/auth-context";
import type { AdsFilters, AdsOptions } from "@/types/ads";

export { dh, exportExcel, exportPdf, useLoader, type ExportColumn } from "@/components/finance/module/finance-ui";

/* ---------- brand ---------- */

export const YELLOW = "#FFC629";
export const META_BLUE = "#0866FF";
export const PLATFORM_COLORS: Record<string, string> = {
  facebook: "#0866FF", instagram: "#E1306C", messenger: "#00B2FF", whatsapp: "#25D366", audience_network: "#7B61FF", threads: "#111111", all: "#8A909B",
  inconnu: "#B8BDC6", non_attribue: "#D5D9DF", website: "#F59E0B", google: "#4285F4", tiktok: "#111111",
};
export const PLATFORM_LABELS: Record<string, string> = {
  facebook: "Facebook", instagram: "Instagram", messenger: "Messenger", whatsapp: "WhatsApp", audience_network: "Audience Network", threads: "Threads",
  all: "Toutes", inconnu: "Plateforme inconnue", non_attribue: "Non attribué", website: "Site web", google: "Google Ads", tiktok: "TikTok",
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

const SECTIONS: [string, string, LucideIcon][] = [
  ["/dashboard/ads", "Tableau de bord", LayoutGrid],
  ["/dashboard/ads/campaigns", "Campagnes", Megaphone],
  ["/dashboard/ads/campaigns/new", "Nouvelle campagne", CirclePlus],
  ["/dashboard/ads/creatives", "Creative Performance", FlaskConical],
  ["/dashboard/ads/appels", "Leads pubs", PhoneCall],
  ["/dashboard/ads/leads", "Leads & agents", Users],
  ["/dashboard/ads/connections", "Connexions", Link2],
];

/** Popups keep the light Ads Manager look even when the admin runs in dark mode. */
export function adsModal({ title, content }: { title?: string; content: ReactNode }) {
  modal.custom({ title, content: <div className="ads-light rounded-xl bg-white p-4 text-[#1A1D23]">{content}</div> });
}

export function AdsShell({ title, subtitle, action, children }: { title: string; subtitle?: ReactNode; action?: ReactNode; children: ReactNode }) {
  const pathname = usePathname();
  const { canManage } = useAdsRole();
  return (
    <div className="ads-light -m-4 flex min-h-full flex-col gap-5 bg-[linear-gradient(180deg,#EEF3FB_0%,#F6F7FB_40%,#F4F5F7_100%)] p-4 text-[#1A1D23] sm:-m-6 sm:p-6 md:-m-8 md:p-8">
      <header className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center justify-between gap-4">
          <div className="relative -ms-4 -mt-4 flex min-w-0 items-center gap-4 rounded-br-[28px] bg-[#0F1B33] py-4 ps-4 pe-10 text-white shadow-[0_10px_30px_-12px_rgba(15,27,51,.55)] sm:-ms-6 sm:-mt-6 sm:ps-6 md:-ms-8 md:-mt-8 md:ps-8 md:[clip-path:polygon(0_0,100%_0,calc(100%-36px)_100%,0_100%)] md:pe-16">
            <span className="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-white p-1 shadow-sm">
              {/* eslint-disable-next-line @next/next/no-img-element */}
              <img src="/WhatsApp_Image_2026-08-28_at_12.59.45-removebg-preview.png" alt="" className="h-full w-full object-contain" />
            </span>
            <span className="hidden text-lg leading-tight font-extrabold tracking-wide uppercase sm:block">Khadmatona<br />Group</span>
            <span className="hidden h-10 w-px bg-white/25 sm:block" aria-hidden="true" />
            <div className="min-w-0">
              <p className="text-[0.8rem] font-extrabold tracking-[0.14em] text-[#FFC629] uppercase">Ads Manager</p>
              <h1 className="text-xl leading-tight font-bold sm:text-2xl">{title}</h1>
            </div>
          </div>
          {action}
        </div>
        {subtitle && <p className="flex items-center gap-2 text-sm text-[#3A404B]"><PlatformLogo platform="meta" size={18} />{subtitle}</p>}
      </header>
      <nav aria-label="Ads Manager" className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
        {SECTIONS.filter(([href]) => canManage || href !== "/dashboard/ads/campaigns/new").map(([href, label, Icon]) => {
          const active = pathname === href;
          return (
            <Link key={href} href={href} aria-current={active ? "page" : undefined}
              className={clsx("inline-flex min-h-11 shrink-0 items-center gap-2 rounded-2xl px-5 text-sm font-semibold whitespace-nowrap transition-all",
                active ? "bg-[#FFC629] text-[#1A1D23] shadow-[0_8px_20px_-10px_rgba(224,168,0,.9)]" : "bg-white text-[#3A404B] shadow-[0_2px_8px_rgba(16,24,40,.06)] hover:-translate-y-0.5 hover:text-[#1A1D23]")}>
              <Icon className="h-[18px] w-[18px]" aria-hidden="true" />
              {label}
            </Link>
          );
        })}
      </nav>
      {children}
    </div>
  );
}

export function Card({ title, icon: Icon, action, children, className }: { title?: ReactNode; icon?: LucideIcon; action?: ReactNode; children: ReactNode; className?: string }) {
  return (
    <section className={clsx("min-w-0 rounded-2xl border border-[#EDF0F4] bg-white p-4 shadow-[0_4px_18px_-6px_rgba(16,24,40,.08)] sm:p-5", className)}>
      {(title || action) && (
        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
          {title && <h2 className="flex items-center gap-2 text-base font-bold">{Icon && <Icon className="h-5 w-5 text-[#0866FF]" aria-hidden="true" />}{title}</h2>}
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

export function Kpi({ label, value, hint, source, icon: Icon, tone }: { label: string; value: string; hint?: string; source: "meta" | "crm"; icon?: LucideIcon; tone?: string }) {
  const color = tone ?? (source === "meta" ? META_BLUE : "#E0A800");
  return (
    <div className="relative flex min-h-[104px] animate-[finance-rise_.5s_ease-out_both] items-start gap-3 overflow-hidden rounded-2xl border border-[#EDF0F4] bg-white px-4 py-4 shadow-[0_4px_18px_-6px_rgba(16,24,40,.08)]">
      {Icon && (
        <span className="grid h-11 w-11 shrink-0 place-items-center rounded-full" style={{ background: `${color}1F`, color }}>
          <Icon className="h-[22px] w-[22px]" aria-hidden="true" />
        </span>
      )}
      <div className="relative z-10 flex min-w-0 flex-col gap-0.5">
        <span className="text-[0.82rem] font-semibold text-[#3A404B]">{label}</span>
        <span className="text-2xl leading-tight font-extrabold tracking-tight tabular-nums sm:text-[1.7rem]">{value}</span>
        {hint && <span className="text-[0.75rem] text-[#5F6672]">{hint}</span>}
      </div>
      <svg aria-hidden="true" viewBox="0 0 200 40" preserveAspectRatio="none" className="pointer-events-none absolute right-0 bottom-0 h-10 w-3/4 opacity-25">
        <path d="M0 40 C60 40 90 10 200 4 L200 40 Z" fill={color} />
      </svg>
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
  return <button type="button" {...props} className={clsx("inline-flex min-h-10 items-center justify-center gap-2 rounded-full bg-[#FFC629] px-5 text-sm font-bold text-[#1A1D23] shadow-[0_8px_20px_-10px_rgba(224,168,0,.9)] hover:brightness-95 disabled:cursor-not-allowed disabled:opacity-50", className)}>{children}</button>;
}

export function GhostButton({ children, className, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement>) {
  return <button type="button" {...props} className={clsx("inline-flex min-h-10 items-center justify-center gap-2 rounded-full border border-[#E3E7EE] bg-white px-5 text-sm font-semibold text-[#1A1D23] shadow-[0_2px_8px_rgba(16,24,40,.06)] hover:bg-[#F8F9FA] disabled:cursor-not-allowed disabled:opacity-50", className)}>{children}</button>;
}

export const inputClass = "min-h-10 w-full rounded-lg border border-[#DADDE3] bg-white px-3 text-sm text-[#1A1D23]";

/** Google-Sheets-like table wrapper. */
export function Sheet({ children, minWidth = 900 }: { children: ReactNode; minWidth?: number }) {
  return (
    <div className="overflow-x-auto rounded-xl border border-[#E3E6EA] bg-white">
      <table className="w-full border-collapse text-[0.82rem] [&_td]:border [&_td]:border-[#E3E6EA] [&_td]:px-2.5 [&_td]:py-2 [&_td]:whitespace-nowrap [&_th]:border [&_th]:border-[#E3E6EA] [&_th]:bg-[#F8F9FA] [&_th]:px-2.5 [&_th]:py-2 [&_th]:text-start [&_th]:font-semibold [&_th]:whitespace-nowrap [&_tbody_tr:hover]:bg-[#FFFBEA]" style={{ minWidth }}>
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
    case "tiktok":
      return <svg {...common}><rect width="24" height="24" rx="6" fill="#111" /><path d="M13.6 5.5h2.2c.2 1.5 1.2 2.7 2.7 2.9v2.2c-1 0-2-.3-2.8-.8v4.6a4.1 4.1 0 1 1-4.1-4.1h.4v2.3h-.4a1.8 1.8 0 1 0 1.9 1.8z" fill="#25F4EE" transform="translate(-.6 -.4)" /><path d="M13.6 5.5h2.2c.2 1.5 1.2 2.7 2.7 2.9v2.2c-1 0-2-.3-2.8-.8v4.6a4.1 4.1 0 1 1-4.1-4.1h.4v2.3h-.4a1.8 1.8 0 1 0 1.9 1.8z" fill="#FE2C55" transform="translate(.6 .4)" /><path d="M13.6 5.5h2.2c.2 1.5 1.2 2.7 2.7 2.9v2.2c-1 0-2-.3-2.8-.8v4.6a4.1 4.1 0 1 1-4.1-4.1h.4v2.3h-.4a1.8 1.8 0 1 0 1.9 1.8z" fill="#fff" /></svg>;
    case "google":
      return <svg {...common}><rect width="24" height="24" rx="6" fill="#fff" /><path d="M20.6 12.2c0-.6-.1-1.2-.2-1.7H12v3.3h4.8a4.1 4.1 0 0 1-1.8 2.7v2.2h2.9c1.7-1.6 2.7-3.9 2.7-6.5z" fill="#4285F4" /><path d="M12 21c2.4 0 4.5-.8 5.9-2.2L15 16.5c-.8.5-1.8.9-3 .9-2.3 0-4.3-1.6-5-3.7H4v2.3A9 9 0 0 0 12 21z" fill="#34A853" /><path d="M7 13.7a5.4 5.4 0 0 1 0-3.4V8H4a9 9 0 0 0 0 8z" fill="#FBBC05" /><path d="M12 6.6c1.3 0 2.5.5 3.4 1.3l2.6-2.6A9 9 0 0 0 4 8l3 2.3c.7-2.1 2.7-3.7 5-3.7z" fill="#EA4335" /></svg>;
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
    <label className="flex min-w-[120px] flex-1 basis-[120px] flex-col gap-1 text-[0.75rem] font-semibold text-[#3A404B]">
      {label}
      <select value={value ?? ""} onChange={(e) => onChange(e.target.value)} className={clsx(inputClass, "min-h-10 rounded-xl text-[0.85rem]")}>
        <option value="">Tous</option>
        {entries.map(([k, v]) => <option key={k} value={k}>{v}</option>)}
      </select>
    </label>
  );
  return (
    <div className="flex flex-wrap items-end gap-3 rounded-2xl border border-[#EDF0F4] bg-white p-3 shadow-[0_4px_18px_-6px_rgba(16,24,40,.08)] sm:p-4">
      <div role="group" aria-label="Période" className="flex flex-wrap items-center gap-1 rounded-full bg-[#F1F4F9] p-1">
        {PRESETS.map(([key, label]) => (
          <button key={key} type="button" onClick={() => state.choose(key)} aria-pressed={state.preset === key}
            className={clsx("min-h-9 rounded-full px-4 text-[0.84rem] font-semibold transition-colors", state.preset === key ? "bg-[#0866FF] text-white shadow-[0_6px_14px_-6px_rgba(8,102,255,.8)]" : "text-[#3A404B] hover:bg-white")}>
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
        <span className="absolute inset-0 flex flex-col items-center justify-center text-center"><span className={clsx("px-5 leading-tight font-extrabold tabular-nums", center.length > 9 ? "text-[0.8rem]" : "text-xl")}>{center}</span><span className="text-[0.68rem] text-[#5F6672]">{caption}</span></span>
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

export function Funnel({ stages, compact = false }: { stages: { key: string; label: string; count: number; rate: number | null; cost_cents: number | null }[]; compact?: boolean }) {
  const mounted = useMounted();
  const max = Math.max(1, ...stages.map((s) => s.count));
  if (compact) {
    return (
      <ol className="flex flex-col gap-2.5">
        {stages.map((s, i) => (
          <li key={s.key} className="flex flex-col gap-1 text-sm">
            <div className="flex items-baseline justify-between gap-2">
              <span className="text-[#3A404B]">{s.label}</span>
              <span className="font-bold tabular-nums">{num(s.count)}</span>
            </div>
            <div className="h-1.5 overflow-hidden rounded-full bg-[#F1F4F9]">
              <div className="h-full rounded-full" style={{ width: mounted ? `${Math.max(3, (s.count / max) * 100)}%` : 0, background: i === 0 ? "#0866FF" : i === 1 ? "#7FA8F5" : "#FFC629", transition: "width .9s ease-out" }} />
            </div>
            {(s.rate !== null || s.cost_cents !== null) && (
              <span className="text-[0.72rem] text-[#5F6672]">{s.rate !== null ? `${pct(s.rate)}` : ""}{s.rate !== null && s.cost_cents !== null ? " · " : ""}{s.cost_cents !== null ? `${money(s.cost_cents)} / unité` : ""}</span>
            )}
          </li>
        ))}
      </ol>
    );
  }
  return (
    <ol className="flex flex-col gap-2">
      {stages.map((s, i) => (
        <li key={s.key} className="grid grid-cols-[minmax(110px,150px)_1fr] items-center gap-3 text-sm sm:grid-cols-[150px_1fr_170px]">
          <span className="text-[#3A404B]">{s.label}</span>
          <div className="h-8 overflow-hidden rounded-lg bg-[#F4F5F7]">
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
