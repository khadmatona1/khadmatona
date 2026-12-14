"use client";

import { useEffect, useRef, useState, type ComponentType } from "react";
import { useTranslations } from "next-intl";
import clsx from "clsx";
import {
  Activity,
  Ban,
  BarChart3,
  Bot,
  Download,
  MoreHorizontal,
  Timer,
  CalendarClock,
  CheckCircle2,
  MessageCircle,
  MessageSquareText,
  PhoneMissed,
  PhoneOff,
  Plus,
  Search,
  Settings,
  Smartphone,
  Users,
  XCircle,
} from "lucide-react";
import Link from "next/link";
import { ContactDetailContent } from "@/components/contacts/contact-detail-content";
import { LeadDetailContent } from "@/components/leads/lead-detail-content";
import { LEAD_SOURCES, LeadSourceBadge, LeadSourceLogo, leadSource } from "@/components/crm/lead-source";
import { ConversationThread } from "@/components/whatsapp/conversation-thread";
import { StartConversationContent } from "@/components/whatsapp/start-conversation-content";
import { modal } from "@/lib/modal";
import { downloadCrmExport, getCrmCounts, getWhatsAppStatus, listConversations, listCrmTags } from "@/lib/whatsapp";
import { CRM_STATUSES, WA_GREEN, avatarColor, crmStatus, dateTimeFormatter, initials } from "@/lib/crm";
import { useAuth } from "@/lib/auth-context";
import { listUsers } from "@/lib/users";
import { openBlacklist, openCreativesCrm, openNumbersManager, openTeamStats } from "@/components/crm/admin-tools";
import type { CrmStatus, LeadSource, WhatsAppConversation, WhatsAppStatus } from "@/types/whatsapp";
import type { User } from "@/types/api";

const POLL_INTERVAL_MS = 10_000;
const PAGE_SIZE = 30;

const listTimeFormatter = new Intl.DateTimeFormat("fr-FR", { day: "numeric", month: "short" });
const todayTimeFormatter = new Intl.DateTimeFormat("fr-FR", { hour: "2-digit", minute: "2-digit" });

function formatWhen(iso: string | null): string {
  if (!iso) return "";
  const date = new Date(iso);
  const today = new Date();
  if (date.toDateString() === today.toDateString()) return todayTimeFormatter.format(date);
  if (date.toDateString() === new Date(today.getTime() - 86_400_000).toDateString()) return "Hier";
  return listTimeFormatter.format(date);
}

const STATUS_ICONS: Record<CrmStatus, ComponentType<{ className?: string; style?: React.CSSProperties }>> = {
  nouveau: MessageSquareText,
  pas_de_reponse_1: PhoneMissed,
  pas_de_reponse_2: PhoneOff,
  reporte: CalendarClock,
  suivi: Activity,
  qualifie: CheckCircle2,
  disqualifie: XCircle,
};

/** WhatsApp's own glyph, drawn as a white bubble on the green tile. */
function WhatsAppGlyph({ className }: { className?: string }) {
  return (
    <svg viewBox="0 0 24 24" className={className} fill="currentColor" aria-hidden="true">
      <path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.9 9.9 0 0 0 4.74 1.21h.01c5.46 0 9.91-4.45 9.91-9.91C21.96 6.45 17.5 2 12.04 2Zm5.8 14.08c-.24.68-1.42 1.32-1.96 1.37-.5.05-1.13.07-1.82-.11-.42-.13-.96-.31-1.65-.61-2.9-1.25-4.79-4.17-4.94-4.36-.14-.19-1.18-1.57-1.18-3s.75-2.13 1.02-2.42c.26-.29.58-.36.77-.36h.55c.18 0 .42-.07.65.5.24.58.82 2.01.89 2.15.07.15.12.32.02.51-.1.19-.14.31-.29.48-.14.17-.3.37-.43.5-.14.14-.29.3-.13.59.17.29.74 1.22 1.58 1.98 1.09.97 2 1.27 2.29 1.42.29.14.46.12.62-.07.17-.19.72-.84.91-1.13.19-.29.38-.24.65-.14.26.1 1.68.79 1.97.94.29.14.48.22.55.34.07.12.07.7-.17 1.38Z" />
    </svg>
  );
}

const control =
  "inline-flex min-h-[44px] items-center gap-2 rounded-xl border border-border bg-surface px-4 text-sm font-semibold text-text shadow-sm transition-colors hover:bg-surface-muted";

/**
 * The CRM WhatsApp: coloured status cards on top, then the conversation list,
 * the selected conversation and the client's file. Admin sees every
 * conversation; a commercial only hers (the API enforces it).
 */
export function WhatsAppInbox({ title, subtitle }: { title: string; subtitle: string }) {
  const t = useTranslations("DashboardWhatsApp");
  const { user } = useAuth();
  const isAdmin = user?.roles?.includes("Admin") ?? false;
  const [tab, setTab] = useState<CrmStatus | "all">("all");
  const [counts, setCounts] = useState<Partial<Record<CrmStatus, number>>>({});
  const [agentId, setAgentId] = useState("");
  const [agents, setAgents] = useState<User[]>([]);
  const [status, setStatus] = useState<WhatsAppStatus | null>(null);
  const [conversations, setConversations] = useState<WhatsAppConversation[]>([]);
  const [total, setTotal] = useState(0);
  const [perPage, setPerPage] = useState(PAGE_SIZE);
  const [searchInput, setSearchInput] = useState("");
  const [search, setSearch] = useState("");
  const [unreadOnly, setUnreadOnly] = useState(false);
  const [tag, setTag] = useState("");
  const [tags, setTags] = useState<{ tag: string; count: number }[]>([]);
  // Separate the leads by where they came from (Meta ads, Google, TikTok, site, direct).
  const [source, setSource] = useState<LeadSource | "">("");
  const [sourceCounts, setSourceCounts] = useState<Partial<Record<LeadSource, number>>>({});
  const [menu, setMenu] = useState(false);
  const [isLoading, setIsLoading] = useState(true);
  const [loadFailed, setLoadFailed] = useState(false);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  // Refreshed with each poll, to flag reminders that are past due.
  const [now, setNow] = useState(0);
  const reloadRef = useRef<() => void>(() => {});

  useEffect(() => {
    let cancelled = false;
    getWhatsAppStatus()
      .then((result) => !cancelled && setStatus(result))
      .catch(() => {
        // Non-blocking - the inbox still lists stored history without it.
      });
    return () => {
      cancelled = true;
    };
  }, []);

  useEffect(() => {
    let cancelled = false;

    async function load() {
      try {
        const [result, crmCounts, tagList] = await Promise.all([
          listConversations({
            perPage,
            search,
            unreadOnly,
            crmStatus: tab === "all" ? undefined : tab,
            assignedUserId: agentId || undefined,
            tag: tag || undefined,
            leadSource: source || undefined,
          }),
          getCrmCounts(agentId || undefined).catch(() => null),
          listCrmTags().catch(() => null),
        ]);
        if (cancelled) return;
        if (crmCounts) setCounts(crmCounts.counts);
        if (crmCounts?.sources) setSourceCounts(crmCounts.sources);
        if (tagList) setTags(tagList);
        setConversations(result.conversations);
        setNow(Date.now());
        setTotal(result.pagination.total);
        setLoadFailed(false);
      } catch {
        if (!cancelled) setLoadFailed(true);
      } finally {
        if (!cancelled) setIsLoading(false);
      }
    }

    reloadRef.current = () => {
      load();
    };
    load();
    const interval = setInterval(load, POLL_INTERVAL_MS);

    return () => {
      cancelled = true;
      clearInterval(interval);
    };
  }, [perPage, search, unreadOnly, tab, agentId, tag, source]);

  useEffect(() => {
    if (!isAdmin) return;
    Promise.all([listUsers({ role: "Commercial", perPage: 100 }), listUsers({ role: "SeniorCommercial", perPage: 100 })])
      .then(([a, b]) => setAgents([...a.users, ...b.users]))
      .catch(() => {});
  }, [isAdmin]);

  function handleConversationChange(updated: WhatsAppConversation) {
    if (updated.blocked_at) {
      // Blocked as spam: it leaves the inbox.
      setSelectedId(null);
      reloadRef.current();
      return;
    }
    if (updated.tags) {
      listCrmTags().then(setTags).catch(() => {});
    }
    setConversations((current) => {
      const before = current.find((c) => c.id === updated.id);
      if (before && before.crm_status !== updated.crm_status) {
        // Moved to another status: refresh the counters (the thread stays open).
        reloadRef.current();
      }
      return current.map((c) => (c.id === updated.id ? { ...c, ...updated } : c));
    });
  }

  function handleStart() {
    modal.custom({
      content: (
        <StartConversationContent
          onStarted={(conversation) => {
            setSelectedId(conversation.id);
            reloadRef.current();
          }}
        />
      ),
    });
  }

  function pickTab(next: CrmStatus | "all") {
    setTab(next);
    setSelectedId(null);
    setIsLoading(true);
  }

  const totalUnread = conversations.reduce((sum, c) => sum + c.unread_count, 0);
  const allCount = CRM_STATUSES.reduce((sum, s) => sum + (counts[s.value] ?? 0), 0);

  return (
    <div className="ads-light -m-4 flex min-h-full flex-col gap-4 bg-[#F4F5F7] p-4 text-[#1A1D23] sm:-m-6 sm:p-6 md:-m-8 md:p-8">
      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div className="flex min-w-0 items-center gap-4">
          <span
            className="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl text-white shadow-md"
            style={{ background: "linear-gradient(145deg, #25D366, #128C7E)" }}
          >
            <WhatsAppGlyph className="h-9 w-9" />
          </span>
          <div className="min-w-0">
            <span className="inline-block rounded-full bg-[#DBEAFE] px-2.5 py-0.5 text-xs font-bold text-[#1D4ED8]">CRM</span>
            <h1 className="font-display text-2xl font-bold text-text sm:text-3xl">{title}</h1>
            <p className="text-sm text-text-muted">{subtitle}</p>
          </div>
        </div>
        <div className="flex w-full flex-wrap gap-2 sm:w-auto">
          {isAdmin && (
            <>
              <label className={clsx(control, "pe-2")}>
                <Users className="h-4 w-4 text-text-muted" aria-hidden="true" />
                <select
                  aria-label="Commerciale"
                  value={agentId}
                  onChange={(e) => {
                    setAgentId(e.target.value);
                    setSelectedId(null);
                  }}
                  className="bg-transparent pe-1 text-sm font-semibold outline-none"
                >
                  <option value="">Toutes les commerciales</option>
                  {agents.map((a) => (
                    <option key={a.id} value={a.id}>
                      {a.name}
                    </option>
                  ))}
                </select>
              </label>
              <Link href="/dashboard/whatsapp/bot" className={control}>
                <Bot className="h-4 w-4 text-text-muted" aria-hidden="true" /> Bot WhatsApp
              </Link>
              <button type="button" className={control} onClick={openCreativesCrm}>
                <BarChart3 className="h-4 w-4 text-text-muted" aria-hidden="true" /> Créatives
              </button>
              <button type="button" className={control} onClick={openTeamStats}>
                <Timer className="h-4 w-4 text-text-muted" aria-hidden="true" /> Équipe
              </button>
              <button type="button" className={control} onClick={openNumbersManager}>
                <Smartphone className="h-4 w-4 text-text-muted" aria-hidden="true" /> Numéros WhatsApp
              </button>
              <div className="relative">
                <button type="button" className={control} onClick={() => setMenu((v) => !v)} aria-label="Plus" aria-expanded={menu}>
                  <MoreHorizontal className="h-4 w-4" aria-hidden="true" />
                </button>
                {menu && (
                  <div className="absolute end-0 z-20 mt-1 w-56 overflow-hidden rounded-xl border border-border bg-surface py-1 text-sm shadow-lg">
                    <button
                      type="button"
                      className="flex w-full items-center gap-2 px-3 py-2.5 text-start hover:bg-surface-muted"
                      onClick={() => {
                        setMenu(false);
                        downloadCrmExport({ assignedUserId: agentId, crmStatus: tab === "all" ? undefined : tab }).catch((e) =>
                          modal.error(e instanceof Error ? e.message : "L’export a échoué."),
                        );
                      }}
                    >
                      <Download className="h-4 w-4 text-text-muted" aria-hidden="true" /> Export Excel
                    </button>
                    <button
                      type="button"
                      className="flex w-full items-center gap-2 px-3 py-2.5 text-start hover:bg-surface-muted"
                      onClick={() => {
                        setMenu(false);
                        openBlacklist();
                      }}
                    >
                      <Ban className="h-4 w-4 text-text-muted" aria-hidden="true" /> Numéros bloqués
                    </button>
                  </div>
                )}
              </div>
            </>
          )}
          <button
            type="button"
            onClick={handleStart}
            className="inline-flex min-h-[44px] w-full items-center justify-center gap-2 rounded-xl px-5 text-sm font-bold text-white shadow-md transition-opacity hover:opacity-90 sm:w-auto"
            style={{ background: WA_GREEN }}
          >
            <Plus className="h-4 w-4" aria-hidden="true" />
            {t("newConversation")}
          </button>
        </div>
      </div>

      {/* Status cards */}
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7">
        {CRM_STATUSES.map((s) => {
          const Icon = STATUS_ICONS[s.value];
          const active = tab === s.value;
          return (
            <button
              key={s.value}
              type="button"
              onClick={() => pickTab(active ? "all" : s.value)}
              aria-pressed={active}
              title={s.hint}
              className={clsx(
                "flex min-h-[72px] items-center gap-2 rounded-2xl px-3 py-3 text-start transition-all hover:-translate-y-0.5",
                active ? "shadow-md ring-2" : "shadow-sm",
              )}
              style={{ background: s.soft, ["--tw-ring-color" as string]: s.color }}
            >
              <Icon className="h-5 w-5 shrink-0" style={{ color: s.color }} />
              <span className="line-clamp-2 min-w-0 flex-1 text-sm leading-tight font-bold text-[#1A1D23]">{s.short}</span>
              <span
                className="flex min-w-[2.25rem] shrink-0 items-center justify-center rounded-lg bg-white px-1.5 py-1 text-lg font-extrabold tabular-nums shadow-sm"
                style={{ color: s.color }}
              >
                {counts[s.value] ?? 0}
              </span>
            </button>
          );
        })}
      </div>

      {/* Connection banner */}
      {status &&
        (status.configured ? (
          <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-[#BBF7D0] bg-[#F0FDF4] px-4 py-3">
            <span className="flex h-10 w-10 items-center justify-center rounded-xl text-white" style={{ background: WA_GREEN }}>
              <WhatsAppGlyph className="h-6 w-6" />
            </span>
            <div className="min-w-0 flex-1">
              <p className="flex items-center gap-1.5 font-bold text-text">
                WhatsApp connecté <CheckCircle2 className="h-4 w-4" style={{ color: WA_GREEN }} aria-hidden="true" />
              </p>
              <p className="text-sm text-text-muted">Messages synchronisés en temps réel.</p>
            </div>
            {isAdmin && (
              <button type="button" onClick={openNumbersManager} className={clsx(control, "border-[#93C5FD] text-[#1D4ED8]")}>
                <Settings className="h-4 w-4" aria-hidden="true" /> Configurer WhatsApp
              </button>
            )}
          </div>
        ) : (
          <div className="flex flex-wrap items-center gap-3 rounded-2xl border border-[#FDE68A] bg-[#FFFBEB] px-4 py-3">
            <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-[#FDE68A] text-[#92400E]">
              <WhatsAppGlyph className="h-6 w-6" />
            </span>
            <div className="min-w-0 flex-1">
              <p className="font-bold text-text">WhatsApp pas encore connecté</p>
              <p className="text-sm text-text-muted">
                Vous pouvez déjà classer les clients et préparer les étiquettes. Les messages arriveront ici dès que le numéro sera relié.
              </p>
            </div>
            {isAdmin && (
              <button type="button" onClick={openNumbersManager} className={control}>
                <Settings className="h-4 w-4" aria-hidden="true" /> Configurer WhatsApp
              </button>
            )}
          </div>
        ))}

      {/* List + conversation + client file */}
      <div className="grid h-[calc(100vh-8rem)] min-h-[34rem] grid-cols-1 gap-4 lg:grid-cols-[22rem_1fr]">
        <section
          className={clsx(
            "flex min-h-0 flex-col overflow-hidden rounded-2xl border border-border bg-surface shadow-sm",
            selectedId !== null && "max-lg:hidden",
          )}
        >
          <div className="flex flex-col gap-3 p-4 pb-3">
            <div className="flex items-center justify-between gap-2">
              <h2 className="text-lg font-bold text-text">Conversations ({total})</h2>
              {totalUnread > 0 && (
                <span className="rounded-full bg-[#2563EB] px-2.5 py-1 text-xs font-bold text-white">
                  {totalUnread} non lue{totalUnread > 1 ? "s" : ""}
                </span>
              )}
            </div>
            <form
              onSubmit={(event) => {
                event.preventDefault();
                setSearch(searchInput.trim());
              }}
              className="relative"
            >
              <Search className="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-text-muted" aria-hidden="true" />
              <input
                type="search"
                value={searchInput}
                onChange={(event) => setSearchInput(event.target.value)}
                onBlur={() => setSearch(searchInput.trim())}
                placeholder="Rechercher un client (nom, numéro…)"
                aria-label={t("searchPlaceholder")}
                className="w-full rounded-xl border border-border bg-surface-muted py-2.5 ps-9 pe-3 text-sm text-text outline-none focus:border-[#2563EB] focus:bg-surface"
              />
            </form>
            <div className="flex flex-wrap gap-1.5">
              <button
                type="button"
                onClick={() => {
                  setUnreadOnly(false);
                  pickTab("all");
                }}
                className={clsx(
                  "inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-bold",
                  tab === "all" && !unreadOnly ? "border-[#2563EB] bg-[#EFF6FF] text-[#1D4ED8]" : "border-border text-text-muted",
                )}
              >
                Toutes <span className="rounded-full bg-[#2563EB] px-1.5 text-[0.65rem] text-white">{allCount}</span>
              </button>
              <button
                type="button"
                onClick={() => setUnreadOnly((v) => !v)}
                className={clsx(
                  "inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-bold",
                  unreadOnly ? "border-[#2563EB] bg-[#EFF6FF] text-[#1D4ED8]" : "border-border text-text-muted",
                )}
              >
                Non lues
              </button>
              {tags.length > 0 && (
                <select
                  aria-label="Filtrer par tag"
                  value={tag}
                  onChange={(e) => {
                    setTag(e.target.value);
                    setSelectedId(null);
                  }}
                  className={clsx(
                    "rounded-full border px-2.5 py-1 text-xs font-bold outline-none",
                    tag ? "border-[#2563EB] bg-[#EFF6FF] text-[#1D4ED8]" : "border-border bg-surface text-text-muted",
                  )}
                >
                  <option value="">Tous les tags</option>
                  {tags.map((t) => (
                    <option key={t.tag} value={t.tag}>
                      {t.tag} ({t.count})
                    </option>
                  ))}
                </select>
              )}
              {tab !== "all" && (
                <button
                  type="button"
                  onClick={() => pickTab("all")}
                  className="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold text-white"
                  style={{ background: crmStatus(tab).color }}
                  title="Retirer le filtre"
                >
                  {crmStatus(tab).short} <span className="rounded-full bg-white/25 px-1.5 text-[0.65rem]">{counts[tab] ?? 0}</span> ✕
                </button>
              )}
            </div>
          </div>

          <div className="flex flex-wrap gap-1.5 px-4 pb-3" role="group" aria-label="Filtrer par source">
            <button
              type="button"
              onClick={() => {
                setSource("");
                setSelectedId(null);
              }}
              className={clsx(
                "inline-flex shrink-0 items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-bold",
                source === "" ? "border-[#1A1D23] bg-[#1A1D23] text-white" : "border-border text-text-muted",
              )}
            >
              Toutes sources
            </button>
            {LEAD_SOURCES.map((s) => {
              const n = sourceCounts[s.value] ?? 0;
              const on = source === s.value;
              return (
                <button
                  key={s.value}
                  type="button"
                  aria-pressed={on}
                  onClick={() => {
                    setSource(on ? "" : s.value);
                    setSelectedId(null);
                  }}
                  className={clsx(
                    "inline-flex shrink-0 items-center gap-1 rounded-full border px-2.5 py-1 text-xs font-bold",
                    !on && "border-border text-text-muted",
                    !on && n === 0 && "opacity-50",
                  )}
                  style={on ? { background: s.soft, borderColor: s.color, color: s.color } : undefined}
                  title={`Leads venus de ${s.label}`}
                >
                  <LeadSourceLogo source={s.value} size={14} />
                  {s.label}
                  <span className="text-[0.65rem] font-semibold opacity-80">{n}</span>
                </button>
              );
            })}
          </div>

          <div className="min-h-0 flex-1 overflow-y-auto border-t border-border">
            {isLoading ? (
              <p className="p-4 text-sm text-text-muted">{t("loading")}</p>
            ) : loadFailed && conversations.length === 0 ? (
              <p className="p-4 text-sm text-error">{t("loadError")}</p>
            ) : conversations.length === 0 ? (
              <div className="p-6 text-center">
                <p className="font-semibold text-text">{t("noConversationsTitle")}</p>
                <p className="mt-1 text-sm text-text-muted">
                  {search || unreadOnly || tag || source || tab !== "all" ? t("noConversationsSearch") : t("noConversations")}
                </p>
              </div>
            ) : (
              <ul>
                {conversations.map((conversation) => {
                  const name = conversation.contact_name ?? conversation.phone ?? conversation.wa_id;
                  const active = conversation.id === selectedId;
                  const color = avatarColor(name);
                  const s = crmStatus(conversation.crm_status);
                  const overdue =
                    conversation.crm_status === "reporte" && conversation.callback_at && new Date(conversation.callback_at).getTime() < now;

                  return (
                    <li key={conversation.id}>
                      <button
                        type="button"
                        onClick={() => setSelectedId(conversation.id)}
                        className={clsx(
                          "flex w-full items-start gap-3 border-b border-border border-s-4 px-3 py-3 text-start transition-colors",
                          active ? "border-s-[#2563EB] bg-[#EFF6FF]" : "border-s-transparent hover:bg-surface-muted",
                        )}
                      >
                        <span
                          className="relative flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-sm font-bold"
                          style={{ background: color.bg, color: color.fg }}
                        >
                          {initials(name) || "#"}
                          <span
                            className="absolute -bottom-0.5 -end-0.5 flex h-5 w-5 items-center justify-center rounded-full bg-white shadow ring-1 ring-black/5"
                            title={`Source : ${leadSource(conversation.lead_source).label}`}
                          >
                            <LeadSourceLogo source={conversation.lead_source} size={13} />
                          </span>
                        </span>
                        <span className="min-w-0 flex-1">
                          <span className="flex items-baseline justify-between gap-2">
                            <span className={clsx("truncate text-sm text-text", conversation.unread_count > 0 ? "font-extrabold" : "font-bold")}>
                              {name}
                            </span>
                            <span
                              className={clsx("shrink-0 text-[0.7rem]", conversation.unread_count > 0 ? "font-bold" : "text-text-muted")}
                              style={conversation.unread_count > 0 ? { color: WA_GREEN } : undefined}
                            >
                              {formatWhen(conversation.last_message_at)}
                            </span>
                          </span>
                          <span className="mt-0.5 flex items-center justify-between gap-2">
                            <span dir="auto" className="truncate text-xs text-text-muted">
                              {conversation.last_message_preview ?? ""}
                            </span>
                            {conversation.unread_count > 0 && (
                              <span
                                className="flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full px-1.5 text-[0.65rem] font-bold text-white"
                                style={{ background: WA_GREEN }}
                              >
                                {conversation.unread_count}
                              </span>
                            )}
                          </span>
                          <span className="mt-1 flex flex-wrap items-center gap-1.5">
                            <LeadSourceBadge source={conversation.lead_source} compact />
                            {tab === "all" && (
                              <span className="rounded-full px-2 py-0.5 text-[0.62rem] font-bold" style={{ background: s.soft, color: s.color }}>
                                {s.short}
                              </span>
                            )}
                            {conversation.crm_status === "reporte" && conversation.callback_at && (
                              <span
                                className={clsx("text-[0.66rem] font-semibold", overdue && "rounded-full bg-[#FEE2E2] px-2 py-0.5 text-[#B91C1C]")}
                                style={overdue ? undefined : { color: crmStatus("reporte").color }}
                              >
                                {overdue ? "En retard · " : "Rappel "}
                                {dateTimeFormatter.format(new Date(conversation.callback_at))}
                              </span>
                            )}
                            {(conversation.tags ?? []).slice(0, 2).map((t) => (
                              <span key={t} className="rounded-full bg-[#EFF6FF] px-2 py-0.5 text-[0.62rem] font-semibold text-[#1D4ED8]">
                                {t}
                              </span>
                            ))}
                            {isAdmin && conversation.assigned_user_name && (
                              <span className="truncate text-[0.66rem] text-text-muted">· {conversation.assigned_user_name}</span>
                            )}
                          </span>
                        </span>
                      </button>
                    </li>
                  );
                })}
              </ul>
            )}

            {conversations.length < total && (
              <div className="p-3 text-center">
                <button type="button" className={control} onClick={() => setPerPage((n) => n + PAGE_SIZE)}>
                  {t("loadMore")}
                </button>
              </div>
            )}
          </div>
        </section>

        <div className={clsx("min-h-0 min-w-0", selectedId === null && "max-lg:hidden")}>
          {selectedId === null ? (
            <div className="flex h-full flex-col items-center justify-center gap-3 rounded-2xl border border-border bg-surface p-8 text-center shadow-sm">
              <span className="flex h-16 w-16 items-center justify-center rounded-full bg-[#DCFCE7]" style={{ color: WA_GREEN }}>
                <MessageCircle className="h-8 w-8" aria-hidden="true" />
              </span>
              <p className="text-lg font-bold text-text">{t("selectConversation")}</p>
              <p className="max-w-xs text-sm text-text-muted">{t("selectConversationHint")}</p>
            </div>
          ) : (
            <ConversationThread
              key={selectedId}
              crm
              conversationId={selectedId}
              onConversationChange={handleConversationChange}
              onBack={() => setSelectedId(null)}
              onOpenLead={(leadId) => modal.custom({ content: <LeadDetailContent id={leadId} /> })}
              onOpenContact={(contactId) => modal.custom({ content: <ContactDetailContent id={contactId} /> })}
            />
          )}
        </div>
      </div>
    </div>
  );
}
