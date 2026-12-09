"use client";

import { useEffect, useState } from "react";
import { Building2, Clock, MoreVertical, Phone, UserRound } from "lucide-react";
import { ConversationProspectPanel } from "@/components/ads/prospect-panel";
import { CrmStatusBar } from "@/components/crm/crm-status-bar";
import { ApiError } from "@/lib/api";
import { WA_GREEN, avatarColor, crmStatus, dateTimeFormatter, initials } from "@/lib/crm";
import { modal } from "@/lib/modal";
import { listUsers } from "@/lib/users";
import { updateConversation } from "@/lib/whatsapp";
import type { User } from "@/types/api";
import type { WhatsAppConversation } from "@/types/whatsapp";

/** The client's file beside the conversation: who it is, where they are in the pipeline, who handles them. */
export function ClientPanel({
  conversation,
  onChange,
  isAdmin,
  seesAds,
  aiAvailable,
  onOpenLead,
  onOpenContact,
}: {
  conversation: WhatsAppConversation;
  onChange: (updated: WhatsAppConversation) => void;
  isAdmin: boolean;
  seesAds: boolean;
  aiAvailable: boolean;
  onOpenLead?: (leadId: number) => void;
  onOpenContact?: (contactId: number) => void;
}) {
  const [agents, setAgents] = useState<User[]>([]);
  const [saving, setSaving] = useState(false);
  const [menu, setMenu] = useState(false);

  useEffect(() => {
    if (!isAdmin) return;
    Promise.all([listUsers({ role: "Commercial", perPage: 100 }), listUsers({ role: "SeniorCommercial", perPage: 100 })])
      .then(([a, b]) => setAgents([...a.users, ...b.users]))
      .catch(() => {});
  }, [isAdmin]);

  async function save(patch: Parameters<typeof updateConversation>[1]) {
    setSaving(true);
    try {
      onChange(await updateConversation(conversation.id, patch));
    } catch (caught) {
      modal.error(caught instanceof ApiError ? caught.message : "Modification impossible.");
    } finally {
      setSaving(false);
    }
  }

  const name = conversation.contact_name ?? conversation.phone ?? conversation.wa_id;
  const phone = conversation.phone ?? `+${conversation.wa_id}`;
  const color = avatarColor(name);
  const status = crmStatus(conversation.crm_status);
  const row = "flex items-center gap-3";
  const rowLabel = "w-24 shrink-0 text-sm font-semibold text-text-muted";

  return (
    <aside className="flex min-h-0 flex-col gap-5 overflow-y-auto rounded-2xl border border-border bg-surface p-5 shadow-sm">
      <div className="flex flex-col gap-3">
        <h3 className="text-lg font-bold text-text">Informations client</h3>
        <div className="flex items-start gap-3">
          <span
            className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full text-base font-bold"
            style={{ background: color.bg, color: color.fg }}
          >
            {initials(name) || "#"}
          </span>
          <div className="min-w-0 flex-1">
            <p className="truncate font-bold text-text">{name}</p>
            <p className="flex items-center gap-1.5 text-sm text-text-muted">
              <Phone className="h-3.5 w-3.5" style={{ color: WA_GREEN }} aria-hidden="true" />
              <bdi dir="ltr">{phone}</bdi>
            </p>
          </div>
          {(conversation.lead_id || conversation.contact_id) && (
            <div className="relative">
              <button
                type="button"
                aria-label="Plus d’options"
                onClick={() => setMenu((v) => !v)}
                className="rounded-lg border border-border p-1.5 text-text-muted hover:bg-surface-muted"
              >
                <MoreVertical className="h-4 w-4" />
              </button>
              {menu && (
                <div className="absolute end-0 z-10 mt-1 w-44 overflow-hidden rounded-xl border border-border bg-surface py-1 text-sm shadow-lg">
                  {conversation.lead_id && onOpenLead && (
                    <button
                      type="button"
                      className="flex w-full items-center gap-2 px-3 py-2 hover:bg-surface-muted"
                      onClick={() => {
                        setMenu(false);
                        onOpenLead(conversation.lead_id!);
                      }}
                    >
                      <Building2 className="h-4 w-4" /> Voir le lead
                    </button>
                  )}
                  {conversation.contact_id && onOpenContact && (
                    <button
                      type="button"
                      className="flex w-full items-center gap-2 px-3 py-2 hover:bg-surface-muted"
                      onClick={() => {
                        setMenu(false);
                        onOpenContact(conversation.contact_id!);
                      }}
                    >
                      <UserRound className="h-4 w-4" /> Voir le contact
                    </button>
                  )}
                </div>
              )}
            </div>
          )}
        </div>
        <div className="flex flex-wrap gap-1.5">
          <span className="rounded-full px-2.5 py-1 text-xs font-bold" style={{ background: status.soft, color: status.color }}>
            {status.label}
          </span>
          {conversation.lead_id && <span className="rounded-full bg-[#DBEAFE] px-2.5 py-1 text-xs font-bold text-[#1D4ED8]">Lead</span>}
          <span className="inline-flex items-center gap-1 rounded-full bg-surface-muted px-2.5 py-1 text-xs font-semibold text-text-muted">
            <Clock className="h-3 w-3" aria-hidden="true" />
            Client depuis {dateTimeFormatter.format(new Date(conversation.created_at))}
          </span>
        </div>
      </div>

      <div className="flex flex-col gap-3 border-t border-border pt-4">
        <h3 className="text-lg font-bold text-text">Suivi</h3>
        <CrmStatusBar key={conversation.id} layout="panel" conversation={conversation} onChange={onChange} />
        <div className={row}>
          <span className={rowLabel}>Assigné à</span>
          {isAdmin ? (
            <select
              aria-label="Assigné à"
              value={conversation.assigned_user_id ?? ""}
              disabled={saving}
              onChange={(e) => save({ assigned_user_id: e.target.value ? Number(e.target.value) : null })}
              className="min-h-[42px] w-full rounded-xl border border-border bg-surface px-3 text-sm font-semibold text-text outline-none"
            >
              <option value="">Personne</option>
              {conversation.assigned_user_id && !agents.some((a) => a.id === conversation.assigned_user_id) && (
                <option value={conversation.assigned_user_id}>
                  {conversation.assigned_user_name ?? `#${conversation.assigned_user_id}`}
                </option>
              )}
              {agents.map((a) => (
                <option key={a.id} value={a.id}>
                  {a.name}
                </option>
              ))}
            </select>
          ) : (
            <span className="min-h-[42px] w-full content-center rounded-xl border border-border bg-surface-muted px-3 text-sm font-semibold text-text">
              {conversation.assigned_user_name ?? "Vous"}
            </span>
          )}
        </div>
        {isAdmin && aiAvailable && (
          <label className="flex items-center gap-2 text-sm font-semibold text-text">
            <input
              type="checkbox"
              checked={conversation.ai_enabled}
              disabled={saving}
              onChange={(e) => save({ ai_enabled: e.target.checked })}
              className="h-4 w-4"
            />
            Réponse automatique (IA)
          </label>
        )}
      </div>

      {/* Ads source: admin / media buyer only, never the commercials. */}
      {seesAds && (
        <div className="overflow-hidden rounded-xl border border-border">
          <ConversationProspectPanel key={conversation.id} conversationId={conversation.id} />
        </div>
      )}
    </aside>
  );
}
