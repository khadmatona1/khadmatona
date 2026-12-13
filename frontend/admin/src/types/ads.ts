export type ProspectStatus =
  | "new" | "to_contact" | "no_answer" | "callback" | "contacted" | "qualifying" | "qualified" | "disqualified"
  | "appointment" | "visited" | "negotiation" | "converted" | "lost";

export type ServiceKey = "sale" | "rental" | "management" | "short_stay";
export type Allocation = "agency" | "property" | "owner" | "service";

export interface AdsFilters {
  from: string;
  to: string;
  account_id?: string;
  campaign_id?: string;
  ad_id?: string;
  platform?: string;
  user_id?: string;
  service?: string;
}

export interface AdAccountRow {
  id: number; external_id: string; name: string; currency: string; timezone: string | null; account_status: number | null; active: boolean;
  spend_cap_cents: number | null; amount_spent_cents: number | null; fx_rate_to_mad: number; is_selected: boolean; last_synced_at: string | null;
}

export interface AdAssetRow { id: number; type: "page" | "instagram" | "whatsapp" | "pixel"; external_id: string; name: string; meta: Record<string, string | null> | null }

export interface AdsSettings {
  capi_enabled: boolean; capi_dataset_id: string | null; alert_spend_without_qualified: number; alert_max_cost_per_qualified: number;
  default_page_id: string | null; default_instagram_id: string | null; default_whatsapp_id: string | null;
}

export interface PlatformAccount {
  id: number; external_id: string; name: string; currency: string; timezone: string | null; active: boolean;
  fx_rate_to_mad: number; is_selected: boolean; last_synced_at: string | null;
}

export interface PlatformStatus {
  configured: boolean;
  connected: boolean;
  redirect_uri: string;
  connection: null | {
    status: "connected" | "needs_reconnect" | "error"; manager_id?: string | null; manager_name?: string | null;
    last_synced_at: string | null; last_error: string | null; connected_at: string | null;
  };
  accounts: PlatformAccount[];
}

export interface ConnectionStatus {
  configured: boolean;
  connected: boolean;
  connection: null | {
    status: "connected" | "needs_reconnect" | "error"; business_id: string | null; business_name: string | null; token_type: "user" | "system";
    token_expires_at: string | null; last_synced_at: string | null; last_error: string | null; connected_at: string | null; settings: AdsSettings;
  };
  permissions: { name: string; granted: boolean }[];
  accounts: AdAccountRow[];
  assets: AdAssetRow[];
  platforms: { key: string; name: string; available: boolean }[];
}

export interface MetaTotals {
  spend_mad_cents: number; impressions: number; reach: number; clicks: number; conversations: number; meta_leads: number;
  active_campaigns: number; cpm_cents: number | null; cpc_cents: number | null; ctr: number | null; cost_per_conversation_cents: number | null;
}

export interface CrmTotals {
  prospects: number; conversations_received: number; messages_received: number; qualified: number; disqualified: number; pending: number; lost: number;
  qualification_rate: number | null; appointments: number; visits: number; negotiations: number; converted: number; revenue_cents: number;
  unattributed: number; cost_per_prospect_cents: number | null; cost_per_qualified_cents: number | null; cac_cents: number | null; roas: number | null;
}

export interface FunnelStage { key: string; label: string; count: number; rate: number | null; cost_cents: number | null }

export interface CampaignRow {
  id: number; external_id: string | null; name: string; objective: string | null; status: string; effective_status: string | null; account: string | null; currency: string | null;
  daily_budget_cents: number | null; lifetime_budget_cents: number | null; start_time: string | null; stop_time: string | null; special_ad_categories: string[];
  service: ServiceKey | null; allocation: Allocation; property_id: number | null; created_in_app: boolean;
  spend_cents: number; spend_mad_cents: number; conversations: number; impressions: number; clicks: number;
  prospects: number; qualified: number; converted: number; revenue_cents: number; cost_per_qualified_cents: number | null; roas: number | null;
  disqualified?: number; messages_received?: number; crm?: Partial<Record<string, number>>;
  pending_requests: { id: number; type: "activate" | "budget"; payload: Record<string, number> }[];
}

export interface Dashboard {
  meta: MetaTotals;
  crm: CrmTotals;
  funnel: FunnelStage[];
  timeseries: { date: string; spend_mad_cents: number; prospects: number; qualified: number }[];
  platforms: Record<string, number>;
  channels: Record<string, number>;
  campaigns: CampaignRow[];
  notes: string[];
  period: { from: string; to: string };
  last_synced_at: string | null;
  connected: boolean;
}

export interface CreativeRow {
  key: string; ad_ids: number[]; name: string; campaign: string | null; type: string; title: string | null; body: string | null; thumbnail_url: string | null; status: string;
  launched_at: string | null; spend_mad_cents: number; conversations: number; impressions: number; clicks: number; prospects: number; qualified: number; disqualified: number;
  appointments: number; visits: number; converted: number; revenue_cents: number; cost_per_message_cents: number | null; cost_per_qualified_cents: number | null;
  qualification_rate: number | null; conversion_rate: number | null; roas: number | null; reliable: boolean; commercial_score: number | null;
  messages_received?: number; crm?: Partial<Record<string, number>>;
}

export interface AgentRow {
  user_id: number; name: string; assigned: number; contacted: number; avg_first_response_minutes: number | null; qualified: number; disqualified: number;
  appointments: number; visits: number; converted: number; revenue_cents: number; conversion_rate: number | null; qualification_rate: number | null;
}

export interface AlertRow { level: "critical" | "warning" | "positive" | "info"; type: string; title: string; why: string; recommendation: string; campaign_id?: number | null }

export interface Qualification {
  request_type?: string; transaction?: "purchase" | "sale" | "rental" | "management"; budget?: string; location?: string;
  property_type?: string; timeline?: string; availability?: string; comment?: string;
}

export interface Prospect {
  id: number; name: string | null; phone: string | null; email: string | null; lead_id: number | null; conversation_id: number | null; channel: string; platform: string | null;
  first_contact_at: string | null; first_response_at: string | null; assigned_user_id: number | null; assigned_user_name: string | null; attributed: boolean;
  campaign_id: number | null; campaign_name: string | null; ad_id: number | null; ad_name: string | null; campaign_external_id: string | null; adset_external_id: string | null;
  ad_external_id: string | null; creative_external_id: string | null; attribution_source: string | null; attribution_ref: string | null; attributed_at: string | null;
  status: ProspectStatus; status_label: string; disqualification_reason: string | null; qualification: Qualification; service: ServiceKey | null; revenue_cents: number | null;
  touches: { source: string; ad_external_id: string | null; headline: string | null; occurred_at: string }[] | null;
  form_id?: string | null; form_answers?: { name: string; value: string }[]; call_attempts?: number; last_call_at?: string | null; callback_at?: string | null; assigned_at?: string | null;
}

export type CallTab = "new" | "no_answer" | "callback" | "qualified" | "disqualified" | "all";
export interface CallLeadRow {
  id: number; phone: string | null; name: string | null; city: string | null; platform: string | null; first_contact_at: string | null; status: ProspectStatus; assigned_user_id: number | null; assigned_user_name: string | null;
  call_attempts: number; callback_at: string | null;
}
export interface CallLeadList {
  items: CallLeadRow[]; counts: Record<CallTab, number>; unassigned: number | null;
  pagination: { current_page: number; last_page: number; total: number };
  commercials: { id: number; name: string }[]; reasons: { value: string; label: string }[]; can_assign: boolean;
}
export type CallOutcome = "no_answer" | "callback" | "qualified" | "disqualified";

export interface ProspectMeta {
  statuses: { value: ProspectStatus; label: string; rank: number }[];
  reasons: { value: string; label: string }[];
  attribution_rule: string;
}

export interface AdsOptions {
  accounts: AdAccountRow[];
  assets: AdAssetRow[];
  settings: AdsSettings | null;
  lead_forms: { id: string; name: string; status?: string }[];
  lead_forms_error?: string | null;
  reusable_ads?: { id: number; name: string; title: string | null; body: string | null; thumbnail_url: string | null; status: string | null; campaign_name: string; campaign_id: number }[];
  social_posts: { id: number; platform_post_id: string; caption: string | null; published_at: string | null; title: string; property_id: number }[];
  users: { id: number; name: string }[];
  properties: { id: number; title: string }[];
  services: Record<ServiceKey, string>;
}

export interface FinanceView {
  months: { month: string; meta_spend_mad_cents: number; finance_invoices_cents: number; difference_cents: number }[];
  allocation: Partial<Record<Allocation, number>>;
  services: Record<string, { spend_mad_cents: number; revenue_cents: number }>;
  properties: { property_id: number; title: string; spend_mad_cents: number; revenue_cents: number; rebilled_to_owner: boolean }[];
  rule: string;
}

export interface ChangeRequest {
  id: number; campaign_id: number; type: "activate" | "budget"; payload: Record<string, number> | null; status: "pending" | "approved" | "rejected";
  requested_by_name: string | null; created_at: string; campaign: { id: number; name: string; daily_budget_cents: number | null; lifetime_budget_cents: number | null } | null;
}

export interface ActionLog { id: number; action: string; summary: string; user: string | null; subject_type: string | null; subject_id: number | null; created_at: string | null }

export interface NewCampaignValues {
  account_id: number | ""; name: string; objective: "messages" | "leads" | "traffic" | "awareness";
  destination: "whatsapp" | "messenger" | "instagram_direct" | "lead_form" | "website";
  service: ServiceKey | ""; allocation: Allocation; property_id: number | "";
  budget_type: "daily" | "lifetime"; budget: string; start_time: string; end_time: string; housing: boolean; country: string;
  page_id: string; instagram_id: string;
  age_min: string; age_max: string;
  location: { type: "country" | "radius" | "city"; country: string; latitude: string; longitude: string; radius_km: string; city_key: string; city_name: string };
  placements: "auto" | "manual"; positions: string[];
  creative: {
    source: "upload" | "social_post" | "page_post" | "existing_ads"; source_ad_ids: number[]; media_type: "image" | "video"; image_url: string; video_url: string; thumbnail_url: string;
    object_story_id: string; message: string; title: string; description: string; cta: string; link: string; lead_form_id: string;
  };
}
