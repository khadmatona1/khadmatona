export type WhatsAppMessageStatus = "queued" | "sent" | "delivered" | "read" | "failed" | "received";
export type WhatsAppDirection = "inbound" | "outbound";
export type WhatsAppSenderType = "customer" | "agent" | "ai" | "system";

/** Where the lead came from (Meta ad, Google, TikTok, site link, our team wrote first, or direct). */
export type LeadSource = "meta" | "google" | "tiktok" | "site" | "team" | "direct";

export interface WhatsAppConversation {
  id: number;
  lead_source?: LeadSource;
  wa_id: string;
  phone: string | null;
  contact_name: string | null;
  lead_id: number | null;
  contact_id: number | null;
  assigned_user_id: number | null;
  assigned_user_name?: string | null;
  ai_enabled: boolean;
  unread_count: number;
  last_message_at: string | null;
  last_message_preview: string | null;
  last_inbound_at: string | null;
  /** Free-form replies are only allowed while true (24h customer-service window). */
  window_open: boolean;
  window_expires_at: string | null;
  business_phone_number_id?: string | null;
  crm_status: CrmStatus;
  crm_status_changed_at: string | null;
  disqualification_reason: string | null;
  callback_at: string | null;
  remind_mode: RemindMode | null;
  remind_at: string | null;
  callback_note: string | null;
  tags?: string[];
  property_id?: number | null;
  property_title?: string | null;
  /** Public page of the linked property. */
  property_url?: string | null;
  blocked_at?: string | null;
  created_at: string;
}

export type CrmStatus =
  | "nouveau"
  | "pas_de_reponse_1"
  | "pas_de_reponse_2"
  | "reporte"
  | "suivi"
  | "qualifie"
  | "disqualifie";

export type RemindMode = "veille" | "jour" | "heure";

export interface MediaItem {
  kind: "image" | "video";
  source: "cloudinary" | "local";
  ref: string;
  preview_url: string;
}

export interface QuickReply {
  id: number;
  label: string;
  color: string;
  body: string | null;
  media: MediaItem[];
  shared: boolean;
  author: string | null;
  can_edit: boolean;
}

export type WhatsAppProvider = "meta" | "ycloud" | "360dialog";

export interface WhatsAppNumber {
  id: number;
  provider: WhatsAppProvider;
  /** Empty for a 360dialog number until its first webhook arrives. */
  phone_number_id: string | null;
  has_api_key: boolean;
  webhook_configured_at: string | null;
  webhook_error: string | null;
  last_webhook_at: string | null;
  display_phone: string | null;
  label: string | null;
  user_id: number | null;
  user_name: string | null;
  /** Other commercials sharing the number: they see and answer all its conversations. */
  member_ids: number[];
  member_names: string[];
}

export interface WhatsAppMessage {
  id: number;
  conversation_id: number;
  direction: WhatsAppDirection;
  sender_type: WhatsAppSenderType;
  sender_user_id: number | null;
  from_phone_app?: boolean;
  sender_name?: string | null;
  /** text, image, audio, video, document, sticker, location, template, ... */
  type: string;
  body: string | null;
  has_media: boolean;
  media_mime: string | null;
  media_filename: string | null;
  /** Photos and videos sent from the CRM, served directly (Cloudinary). */
  outbound_media?: { kind: string; preview_url: string | null; url: string | null } | null;
  /** Click-to-WhatsApp ad the client tapped before writing (Meta referral). */
  ad?: { source_url: string | null; headline: string | null; body: string | null; source_type: string | null } | null;
  status: WhatsAppMessageStatus;
  error_code: string | null;
  error_message: string | null;
  sent_at: string | null;
  delivered_at: string | null;
  read_at: string | null;
  occurred_at: string;
}

export interface WhatsAppStatus {
  configured: boolean;
  webhooks_ready: boolean;
  ai_enabled: boolean;
  default_template: { name: string; language: string };
  /** Admin only. */
  webhook_url?: string;
}

export interface WhatsAppTemplate {
  name: string;
  language: string;
  status: string;
  body_params: number;
}

export interface StartConversationValues {
  phone: string;
  contactName?: string;
  templateName?: string;
  templateLanguage?: string;
  params?: string[];
}

export interface ConversationNote {
  id: number;
  body: string;
  author: string | null;
  can_delete: boolean;
  created_at: string;
}

export interface BlacklistEntry {
  id: number;
  wa_id: string;
  reason: string | null;
  contact_name: string | null;
  blocked_by: string | null;
  created_at: string;
}

export interface TeamAgentStats {
  user_id: number;
  name: string;
  conversations: number;
  statuses: Record<CrmStatus, number>;
  avg_first_reply_minutes: number | null;
  replied_within_15: number | null;
  waiting_now: number;
}
