"use client";

import { useEffect, useState } from "react";
import { Ban, Building2, Clock, MoreVertical, Phone, Send, StickyNote, Tag, Trash2, UserRound, X } from "lucide-react";
import { openPropertyPicker } from "@/components/crm/property-picker";
import { ConversationProspectPanel } from "@/components/ads/prospect-panel";
import { CrmStatusBar } from "@/components/crm/crm-status-bar";
import { ApiError } from "@/lib/api";
import { WA_GREEN, avatarColor, crmStatus, dateTimeFormatter, initials } from "@/lib/crm";
import { modal } from "@/lib/modal";
import { listUsers } from "@/lib/users";
import { LEAD_SOURCES, LeadSourceBadge } from "@/components/crm/lead-source";
import { addNote, blockConversation, deleteNote, listNotes, sendPropertyCard, updateConversation, updateConversationDetails } from "@/lib/whatsapp";
import type { User } from "@/types/api";
import type { ConversationNote, LeadSource, WhatsAppConversation, WhatsAppMessage } from "@/types/whatsapp";

const TAG_SUGGESTIONS = ["Achat", "Location", "Location courte durée", "Appartement", "Villa", "Riad", "Terrain", "Budget < 1 M", "Budget 1–3 M", "Budget > 3 M", "Guéliz", "Hivernage", "Palmeraie", "Targa", "Route de l’Ourika"];

/** The client's file beside the conversation: who it is, where they are in the pipeline, who handles them. */
export function ClientPanel({
  conversation,
  onChange,
  isAdmin,
  seesAds,
  aiAvailable,
  onOpenLead,
  onOpenContact,
  onMessagesSent,
  canSend,
}: {
  conversation: WhatsAppConversation;
  /** Messages sent from the panel (property card) land in the thread. */
  onMessagesSent?: (messages: WhatsAppMessage[]) => void;
  canSend?: boolean;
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
  const [notes, setNotes] = useState<ConversationNote[]>([]);
  const [noteDraft, setNoteDraft] = useState("");
  const [tagDraft, setTagDraft] = useState("");

  useEffect(() => {
    listNotes(conversation.id).then(setNotes).catch(() => {});
  }, [conversation.id]);

  async function saveDetails(values: { tags?: string[]; property_id?: number | null }) {
    setSaving(true);
    try {
      onChange(await updateConversationDetails(conversation.id, values));
    } catch (caught) {
      modal.error(caught instanceof ApiError ? caught.message : "Modification impossible.");
    } finally {
      setSaving(false);
    }
  }

  const tags = conversation.tags ?? [];
  function addTag(raw: string) {
    const tag = raw.trim().slice(0, 40);
    setTagDraft("");
    if (!tag || tags.includes(tag) || tags.length >= 12) return;
    saveDetails({ tags: [...tags, tag] });
  }

  async function submitNote() {
    const body = noteDraft.trim();
    if (!body) return;
    try {
      const note = await addNote(conversation.id, body);
      setNotes((n) => [note, ...n]);
      setNoteDraft("");
    } catch (caught) {
      modal.error(caught instanceof ApiError ? caught.message : "La note n’a pas pu être enregistrée.");
    }
  }

  // Sending 3 photos takes a few seconds: block double clicks meanwhile.
  const [sendingCard, setSendingCard] = useState(false);
  function sendCard(propertyId: number) {
    setSendingCard(true);
    return sendPropertyCard(conversation.id, propertyId)
      .then((sent) => {
        onMessagesSent?.(sent);
        onChange({ ...conversation, property_id: propertyId });
      })
      .finally(() => setSendingCard(false));
  }

  function block() {
    modal.confirm({
      message: "Bloquer ce numéro ? Ses messages n’arriveront plus dans le CRM (un admin peut le débloquer).",
      confirmLabel: "Bloquer",
      cancelLabel: "Annuler",
      onConfirm: async () => {
        onChange(await blockConversation(conversation.id, "Spam"));
      },
    });
  }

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
          <LeadSourceBadge source={conversation.lead_source} />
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
        {isAdmin && (
          <div className={row}>
            <span className={rowLabel}>Source</span>
            <select
              aria-label="Source du lead"
              value={conversation.lead_source ?? "direct"}
              disabled={saving}
              onChange={(e) => save({ lead_source: e.target.value as LeadSource })}
              className="min-h-[42px] w-full rounded-xl border border-border bg-surface px-3 text-sm font-semibold text-text outline-none"
            >
              {LEAD_SOURCES.map((s) => (
                <option key={s.value} value={s.value}>
                  {s.label}
                </option>
              ))}
            </select>
          </div>
        )}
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

      <div className="flex flex-col gap-2.5 border-t border-border pt-4">
        <h3 className="flex items-center gap-2 text-base font-bold text-text">
          <Tag className="h-4 w-4 text-text-muted" aria-hidden="true" /> Tags
        </h3>
        <div className="flex flex-wrap gap-1.5">
          {tags.map((tag) => (
            <span key={tag} className="inline-flex items-center gap-1 rounded-full bg-[#EFF6FF] px-2.5 py-1 text-xs font-bold text-[#1D4ED8]">
              {tag}
              <button type="button" aria-label={`Retirer ${tag}`} disabled={saving} onClick={() => saveDetails({ tags: tags.filter((t) => t !== tag) })}>
                <X className="h-3 w-3" />
              </button>
            </span>
          ))}
          {tags.length === 0 && <span className="text-xs text-text-muted">Aucun tag.</span>}
        </div>
        <form
          onSubmit={(e) => {
            e.preventDefault();
            addTag(tagDraft);
          }}
        >
          <input
            list={`tag-suggestions-${conversation.id}`}
            value={tagDraft}
            maxLength={40}
            onChange={(e) => setTagDraft(e.target.value)}
            placeholder="Ajouter un tag (Achat, budget, quartier…)"
            className="w-full rounded-xl border border-border bg-surface-muted px-3 py-2 text-sm outline-none focus:border-[#2563EB] focus:bg-surface"
          />
          <datalist id={`tag-suggestions-${conversation.id}`}>
            {TAG_SUGGESTIONS.filter((t) => !tags.includes(t)).map((t) => (
              <option key={t} value={t} />
            ))}
          </datalist>
        </form>
        <div className="flex flex-wrap gap-1">
          {TAG_SUGGESTIONS.filter((t) => !tags.includes(t)).slice(0, 6).map((t) => (
            <button key={t} type="button" onClick={() => addTag(t)} className="rounded-full border border-dashed border-border px-2 py-0.5 text-[0.7rem] text-text-muted hover:text-text">
              + {t}
            </button>
          ))}
        </div>
      </div>

      <div className="flex flex-col gap-2.5 border-t border-border pt-4">
        <h3 className="flex items-center gap-2 text-base font-bold text-text">
          <Building2 className="h-4 w-4 text-text-muted" aria-hidden="true" /> Bien recherché
        </h3>
        {conversation.property_id ? (
          <div className="flex flex-col gap-2 rounded-xl border border-border bg-surface-muted p-3">
            <p className="text-sm font-bold text-text">{conversation.property_title ?? `Bien #${conversation.property_id}`}</p>
            {conversation.property_url && (
              <a href={conversation.property_url} target="_blank" rel="noopener noreferrer" className="text-xs font-semibold text-[#027EB5] underline">
                Voir l&apos;annonce sur le site
              </a>
            )}
            <div className="flex flex-wrap gap-2">
              <button
                type="button"
                disabled={!canSend || sendingCard}
                onClick={() => sendCard(conversation.property_id!).catch((e) => modal.error(e instanceof ApiError ? e.message : "Envoi impossible."))}
                className="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold text-white disabled:opacity-50"
                style={{ background: WA_GREEN }}
              >
                <Send className="h-3.5 w-3.5" aria-hidden="true" /> {sendingCard ? "Envoi…" : "Envoyer la fiche"}
              </button>
              <button
                type="button"
                onClick={() => openPropertyPicker("Lier un autre bien", "Lier", (p) => saveDetails({ property_id: p.id }))}
                className="rounded-lg border border-border bg-surface px-3 py-1.5 text-xs font-semibold text-text"
              >
                Changer
              </button>
              <button type="button" onClick={() => saveDetails({ property_id: null })} className="px-1 text-xs text-text-muted underline">
                Retirer
              </button>
            </div>
          </div>
        ) : (
          <button
            type="button"
            onClick={() => openPropertyPicker("Lier un bien au client", "Lier", (p) => saveDetails({ property_id: p.id }))}
            className="rounded-xl border border-dashed border-border px-3 py-2.5 text-start text-sm text-text-muted hover:text-text"
          >
            + Lier un bien à ce client
          </button>
        )}
      </div>

      <div className="flex flex-col gap-2.5 border-t border-border pt-4">
        <h3 className="flex items-center gap-2 text-base font-bold text-text">
          <StickyNote className="h-4 w-4 text-text-muted" aria-hidden="true" /> Notes internes
        </h3>
        <p className="-mt-1.5 text-[0.7rem] text-text-muted">Visibles par l’équipe uniquement, jamais envoyées au client.</p>
        <div className="flex gap-2">
          <textarea
            value={noteDraft}
            onChange={(e) => setNoteDraft(e.target.value)}
            rows={2}
            maxLength={2000}
            dir="auto"
            placeholder="Ex. veut visiter samedi avec son mari"
            className="min-h-[2.75rem] w-full resize-y rounded-xl border border-border bg-[#FFFBEB] px-3 py-2 text-sm outline-none focus:border-[#D97706]"
          />
          <button
            type="button"
            onClick={submitNote}
            disabled={!noteDraft.trim()}
            className="self-end rounded-lg bg-[#D97706] px-3 py-2 text-xs font-bold text-white disabled:opacity-50"
          >
            Ajouter
          </button>
        </div>
        {notes.map((note) => (
          <div key={note.id} className="rounded-xl bg-[#FFFBEB] px-3 py-2 text-sm">
            <p dir="auto" className="whitespace-pre-wrap text-text">{note.body}</p>
            <p className="mt-1 flex items-center justify-between text-[0.68rem] text-[#92400E]">
              <span>
                {note.author ?? "—"} · {dateTimeFormatter.format(new Date(note.created_at))}
              </span>
              {note.can_delete && (
                <button
                  type="button"
                  aria-label="Supprimer la note"
                  onClick={() => deleteNote(note.id).then(() => setNotes((n) => n.filter((x) => x.id !== note.id))).catch(() => {})}
                >
                  <Trash2 className="h-3.5 w-3.5" />
                </button>
              )}
            </p>
          </div>
        ))}
      </div>

      {/* Ads source: admin / media buyer only, never the commercials. */}
      {seesAds && (
        <div className="overflow-hidden rounded-xl border border-border">
          <ConversationProspectPanel key={conversation.id} conversationId={conversation.id} />
        </div>
      )}

      <button
        type="button"
        onClick={block}
        className="inline-flex items-center justify-center gap-2 rounded-xl border border-[#FECACA] px-3 py-2 text-xs font-bold text-[#B91C1C] hover:bg-[#FEF2F2]"
      >
        <Ban className="h-4 w-4" aria-hidden="true" /> Bloquer ce numéro (spam)
      </button>
    </aside>
  );
}
