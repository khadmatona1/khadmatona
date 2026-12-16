import { api } from "@/lib/api";
import type { Pagination } from "@/types/property";
import type {
  CrmStatus,
  LeadSource,
  MediaItem,
  QuickReply,
  RemindMode,
  StartConversationValues,
  WhatsAppNumber,
  ConversationNote,
  BlacklistEntry,
  TeamAgentStats,
  WhatsAppConversation,
  WhatsAppMessage,
  WhatsAppStatus,
  WhatsAppTemplate,
} from "@/types/whatsapp";

const BASE = "/api/v1/whatsapp";

export function getWhatsAppStatus(): Promise<WhatsAppStatus> {
  return api.get<WhatsAppStatus>(`${BASE}/status`);
}

export function listWhatsAppTemplates(): Promise<WhatsAppTemplate[]> {
  return api.get<WhatsAppTemplate[]>(`${BASE}/templates`);
}

export interface ListConversationsParams {
  perPage?: number;
  search?: string;
  unreadOnly?: boolean;
  leadId?: number | string;
  crmStatus?: CrmStatus | CrmStatus[];
  assignedUserId?: number | string;
  tag?: string;
  leadSource?: string;
}

export async function listConversations(
  params: ListConversationsParams = {},
): Promise<{ conversations: WhatsAppConversation[]; pagination: Pagination }> {
  const query = new URLSearchParams();
  query.set("per_page", String(params.perPage ?? 30));
  if (params.search) query.set("filter[search]", params.search);
  if (params.unreadOnly) query.set("filter[unread]", "1");
  if (params.leadId !== undefined) query.set("filter[lead_id]", String(params.leadId));
  if (params.crmStatus) {
    query.set("filter[crm_status]", Array.isArray(params.crmStatus) ? params.crmStatus.join(",") : params.crmStatus);
  }
  if (params.assignedUserId) query.set("filter[assigned_user_id]", String(params.assignedUserId));
  if (params.tag) query.set("filter[tag]", params.tag);
  if (params.leadSource) query.set("filter[lead_source]", params.leadSource);

  const envelope = await api.getWithMeta<WhatsAppConversation[]>(`${BASE}/conversations?${query.toString()}`);

  return {
    conversations: envelope.data,
    pagination: (envelope.meta?.pagination as Pagination) ?? {
      current_page: 1,
      last_page: 1,
      per_page: params.perPage ?? 30,
      total: envelope.data.length,
    },
  };
}

export function getConversation(id: number): Promise<WhatsAppConversation> {
  return api.get<WhatsAppConversation>(`${BASE}/conversations/${id}`);
}

export async function listMessages(
  conversationId: number,
  options: { beforeId?: number; limit?: number } = {},
): Promise<{ messages: WhatsAppMessage[]; hasMore: boolean }> {
  const query = new URLSearchParams();
  query.set("limit", String(options.limit ?? 50));
  if (options.beforeId !== undefined) query.set("before_id", String(options.beforeId));

  const envelope = await api.getWithMeta<WhatsAppMessage[]>(
    `${BASE}/conversations/${conversationId}/messages?${query.toString()}`,
  );

  return { messages: envelope.data, hasMore: Boolean(envelope.meta?.has_more) };
}

export function sendWhatsAppMessage(conversationId: number, body: string): Promise<WhatsAppMessage> {
  return api.post<WhatsAppMessage>(`${BASE}/conversations/${conversationId}/messages`, { body });
}

export function sendWhatsAppTemplate(
  conversationId: number,
  template: { name: string; language: string; params?: string[] },
): Promise<WhatsAppMessage> {
  return api.post<WhatsAppMessage>(`${BASE}/conversations/${conversationId}/templates`, template);
}

export function startConversation(
  values: StartConversationValues,
): Promise<{ conversation: WhatsAppConversation; message: WhatsAppMessage }> {
  return api.post(`${BASE}/conversations/start`, {
    phone: values.phone,
    contact_name: values.contactName || undefined,
    name: values.templateName || undefined,
    language: values.templateLanguage || undefined,
    params: values.params && values.params.length > 0 ? values.params : undefined,
  });
}

export function markConversationRead(id: number): Promise<WhatsAppConversation> {
  return api.post<WhatsAppConversation>(`${BASE}/conversations/${id}/read`, {});
}

/** Admin only. */
export function updateConversation(
  id: number,
  patch: { assigned_user_id?: number | null; lead_id?: number | null; contact_id?: number | null; ai_enabled?: boolean; lead_source?: LeadSource },
): Promise<WhatsAppConversation> {
  return api.patch<WhatsAppConversation>(`${BASE}/conversations/${id}`, patch);
}

/**
 * Attachments are served by an authenticated proxy (Meta's own URLs expire
 * within minutes and need our token). In the browser the API is same-origin
 * via the Next proxy, so a relative URL carries the session cookie.
 */
export function whatsappMediaUrl(messageId: number): string {
  return `${BASE}/messages/${messageId}/media`;
}

/* ------------------------------------------------------------------ CRM */

export function getCrmCounts(
  assignedUserId?: number | string,
): Promise<{ counts: Record<CrmStatus, number>; sources?: Partial<Record<LeadSource, number>> }> {
  return api.get(`${BASE}/crm/counts${assignedUserId ? `?assigned_user_id=${assignedUserId}` : ""}`);
}

export function updateCrmStatus(
  id: number,
  values: {
    status: CrmStatus;
    callback_at?: string | null;
    remind_mode?: RemindMode | null;
    callback_note?: string | null;
    disqualification_reason?: string | null;
  },
): Promise<WhatsAppConversation> {
  return api.put<WhatsAppConversation>(`${BASE}/conversations/${id}/crm`, values);
}

interface UploadTicket {
  mode: "cloudinary" | "server";
  upload_url: string;
  api_key: string;
  folder: string;
  timestamp: string;
  signature: string;
}

function uploadWithProgress(url: string, form: FormData, onProgress: (ratio: number) => void): Promise<Record<string, unknown>> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open("POST", url);
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable) onProgress(event.loaded / event.total);
    };
    xhr.onload = () => {
      try {
        const body = JSON.parse(xhr.responseText);
        if (xhr.status >= 200 && xhr.status < 300) resolve(body);
        else reject(new Error(body?.error?.message ?? "Téléversement refusé."));
      } catch {
        reject(new Error("Téléversement refusé."));
      }
    };
    xhr.onerror = () => reject(new Error("Connexion perdue pendant le téléversement."));
    xhr.send(form);
  });
}

/** One photo or video: straight to Cloudinary with a ticket signed by the API (or through the API without Cloudinary). */
export async function uploadWhatsAppMedia(file: File, onProgress: (ratio: number) => void = () => {}): Promise<MediaItem> {
  const ticket = await api.post<UploadTicket>(`${BASE}/media/upload-ticket`);

  if (ticket.mode === "server") {
    const form = new FormData();
    form.append("file", file);
    const media = await api.postForm<MediaItem>(`${BASE}/media/upload`, form);
    onProgress(1);
    return media;
  }

  const form = new FormData();
  form.append("file", file);
  form.append("api_key", ticket.api_key);
  form.append("timestamp", ticket.timestamp);
  form.append("folder", ticket.folder);
  form.append("signature", ticket.signature);
  const result = await uploadWithProgress(ticket.upload_url, form, onProgress);
  const kind = result.resource_type === "video" ? "video" : "image";
  const secure = String(result.secure_url ?? "");
  const preview = kind === "video"
    ? secure.replace("/video/upload/", "/video/upload/so_0,c_fill,w_480,h_360/").replace(/\.[a-z0-9]+$/i, ".jpg")
    : secure.replace("/image/upload/", "/image/upload/c_limit,w_640/f_auto,q_auto/");
  return { kind, source: "cloudinary", ref: String(result.public_id ?? ""), preview_url: preview };
}

export function sendWhatsAppMedia(conversationId: number, media: MediaItem, caption?: string): Promise<WhatsAppMessage> {
  return api.post<WhatsAppMessage>(`${BASE}/conversations/${conversationId}/media`, {
    media: { kind: media.kind, source: media.source, ref: media.ref },
    caption: caption || undefined,
  });
}

export function listQuickReplies(): Promise<QuickReply[]> {
  return api.get<QuickReply[]>(`${BASE}/quick-replies`);
}

export interface QuickReplyValues {
  label: string;
  color: string;
  body: string;
  media: MediaItem[];
  shared: boolean;
}

function quickReplyBody(values: QuickReplyValues) {
  return {
    label: values.label,
    color: values.color,
    body: values.body || null,
    media: values.media.map((m) => ({ kind: m.kind, source: m.source, ref: m.ref })),
    shared: values.shared,
  };
}

export function createQuickReply(values: QuickReplyValues): Promise<QuickReply> {
  return api.post<QuickReply>(`${BASE}/quick-replies`, quickReplyBody(values));
}

export function updateQuickReply(id: number, values: QuickReplyValues): Promise<QuickReply> {
  return api.put<QuickReply>(`${BASE}/quick-replies/${id}`, quickReplyBody(values));
}

export function deleteQuickReply(id: number): Promise<void> {
  return api.delete<void>(`${BASE}/quick-replies/${id}`);
}

export function sendQuickReply(conversationId: number, quickReplyId: number): Promise<WhatsAppMessage[]> {
  return api.post<WhatsAppMessage[]>(`${BASE}/conversations/${conversationId}/quick-replies/${quickReplyId}`, {});
}

/** Admin: each commercial's WhatsApp Business number. */
export function listWhatsAppNumbers(): Promise<WhatsAppNumber[]> {
  return api.get<WhatsAppNumber[]>(`${BASE}/numbers`);
}

export function saveWhatsAppNumber(
  values: {
    provider: "meta" | "ycloud" | "360dialog";
    phone_number_id?: string;
    api_key?: string;
    display_phone?: string;
    label?: string;
    brand?: string | null;
    user_id?: number | null;
    member_ids?: number[];
  },
  id?: number,
): Promise<WhatsAppNumber> {
  return id ? api.put<WhatsAppNumber>(`${BASE}/numbers/${id}`, values) : api.post<WhatsAppNumber>(`${BASE}/numbers`, values);
}

/** Re-points a 360dialog number's webhook at the CRM. */
export function configureNumberWebhook(id: number): Promise<WhatsAppNumber> {
  return api.post<WhatsAppNumber>(`${BASE}/numbers/${id}/webhook`, {});
}

export function deleteWhatsAppNumber(id: number): Promise<void> {
  return api.delete<void>(`${BASE}/numbers/${id}`);
}

/* ---------- CRM extras ---------- */

export function updateConversationDetails(id: number, values: { tags?: string[]; property_id?: number | null }): Promise<WhatsAppConversation> {
  return api.put<WhatsAppConversation>(`${BASE}/conversations/${id}/details`, values);
}

export function listCrmTags(): Promise<{ tag: string; count: number }[]> {
  return api.get<{ tag: string; count: number }[]>(`${BASE}/crm/tags`);
}

export function listNotes(conversationId: number): Promise<ConversationNote[]> {
  return api.get<ConversationNote[]>(`${BASE}/conversations/${conversationId}/notes`);
}

export function addNote(conversationId: number, body: string): Promise<ConversationNote> {
  return api.post<ConversationNote>(`${BASE}/conversations/${conversationId}/notes`, { body });
}

export function deleteNote(id: number): Promise<void> {
  return api.delete<void>(`${BASE}/notes/${id}`);
}

export function blockConversation(id: number, reason?: string): Promise<WhatsAppConversation> {
  return api.post<WhatsAppConversation>(`${BASE}/conversations/${id}/block`, { reason: reason || null });
}

export function listBlacklist(): Promise<BlacklistEntry[]> {
  return api.get<BlacklistEntry[]>(`${BASE}/blacklist`);
}

export function unblockNumber(entryId: number): Promise<void> {
  return api.delete<void>(`${BASE}/blacklist/${entryId}`);
}

export function searchCrmProperties(search: string): Promise<{ id: number; title: string }[]> {
  return api.get<{ id: number; title: string }[]>(`${BASE}/crm/properties?search=${encodeURIComponent(search)}`);
}

export function sendPropertyCard(conversationId: number, propertyId: number): Promise<WhatsAppMessage[]> {
  return api.post<WhatsAppMessage[]>(`${BASE}/conversations/${conversationId}/property-card`, { property_id: propertyId });
}

export function getTeamStats(days = 30): Promise<{ days: number; agents: TeamAgentStats[] }> {
  return api.get<{ days: number; agents: TeamAgentStats[] }>(`${BASE}/crm/team?days=${days}`);
}

/** Downloads the CSV (opens in Excel) with the session cookie. */
export async function downloadCrmExport(filters: { assignedUserId?: string; crmStatus?: string } = {}): Promise<void> {
  const query = new URLSearchParams();
  if (filters.assignedUserId) query.set("assigned_user_id", filters.assignedUserId);
  if (filters.crmStatus) query.set("crm_status", filters.crmStatus);
  const response = await fetch(`${BASE}/crm/export?${query.toString()}`, { credentials: "include", headers: { Accept: "text/csv" } });
  if (!response.ok) throw new Error("L’export a échoué.");
  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = `crm-whatsapp-${new Date().toISOString().slice(0, 10)}.csv`;
  document.body.appendChild(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}
