import { api } from "@/lib/api";
import type {
  ActionLog, AdsFilters, AdsOptions, AdsSettings, AgentRow, AlertRow, CampaignRow, ChangeRequest, ConnectionStatus, CreativeRow, Dashboard,
  FinanceView, NewCampaignValues, PlatformStatus, Prospect, ProspectMeta, CallLeadList, CallOutcome, CallTab,
} from "@/types/ads";
import type { Pagination } from "@/types/property";

const BASE = "/api/v1/ads";

export function query(params: object): string {
  const search = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && value !== "") search.set(key, String(value));
  }
  return search.toString();
}

export const getConnection = () => api.get<ConnectionStatus>(`${BASE}/connection`);
export const getAuthUrl = () => api.get<{ url: string }>(`${BASE}/connection/auth-url`);
export const completeAuth = (code: string, state: string) => api.post<ConnectionStatus>(`${BASE}/connection/callback`, { code, state });
export const connectToken = (access_token: string) => api.post<ConnectionStatus>(`${BASE}/connection/token`, { access_token });
export const refreshConnection = () => api.post<ConnectionStatus>(`${BASE}/connection/refresh`, {});
export const disconnect = () => api.delete<ConnectionStatus>(`${BASE}/connection`);
export const saveSettings = (values: Partial<AdsSettings> & { accounts?: { id: number; fx_rate_to_mad?: number; is_selected?: boolean }[] }) =>
  api.put<ConnectionStatus>(`${BASE}/connection/settings`, values);
export const syncNow = (days?: number) => api.post<{ accounts: number; campaigns: number; ads: number; insight_rows: number; prospects_linked: number }>(`${BASE}/sync`, days ? { days } : {});
export const getOptions = (pageId?: string) => api.get<AdsOptions>(`${BASE}/options?${query({ page_id: pageId })}`);
export const createLeadForm = (page_id: string, name: string) =>
  api.post<{ id: string; name: string; subscribed: boolean }>(`${BASE}/lead-forms`, { page_id, name, privacy_url: "https://khadmatona.com/confidentialite", language: "ar" });
/** Google Ads / TikTok Ads: same endpoints under /ads/{platform}. */
export type AdPlatform = "google" | "tiktok";
export const platformApi = (p: AdPlatform) => ({
  status: () => api.get<PlatformStatus>(`${BASE}/${p}/connection`),
  authUrl: () => api.get<{ url: string }>(`${BASE}/${p}/connection/auth-url`),
  complete: (code: string, state: string) => api.post<PlatformStatus>(`${BASE}/${p}/connection/callback`, { code, state }),
  refresh: () => api.post<PlatformStatus>(`${BASE}/${p}/connection/refresh`, {}),
  saveAccounts: (accounts: { id: number; fx_rate_to_mad?: number; is_selected?: boolean }[]) => api.put<PlatformStatus>(`${BASE}/${p}/connection/accounts`, { accounts }),
  disconnect: () => api.delete<PlatformStatus>(`${BASE}/${p}/connection`),
  sync: (days?: number) => api.post<{ accounts: number; campaigns: number; ads: number; insight_rows: number }>(`${BASE}/${p}/sync`, days ? { days } : {}),
});
export const getLogs = (campaignId?: number) => api.get<ActionLog[]>(`${BASE}/logs?${query({ campaign_id: campaignId })}`);

export const getDashboard = (f: AdsFilters) => api.get<Dashboard>(`${BASE}/dashboard?${query(f)}`);
export const getCreatives = (f: AdsFilters) => api.get<CreativeRow[]>(`${BASE}/creatives?${query(f)}`);
export const getAgents = (f: AdsFilters) => api.get<AgentRow[]>(`${BASE}/agents?${query(f)}`);
export const getAlerts = () => api.get<AlertRow[]>(`${BASE}/alerts`);
export const getFinance = (f: AdsFilters) => api.get<FinanceView>(`${BASE}/finance?${query(f)}`);

export const getCampaigns = (f: AdsFilters) => api.get<CampaignRow[]>(`${BASE}/campaigns?${query(f)}`);
export const createCampaign = (v: NewCampaignValues) => {
  const body = {
    ...v,
    property_id: v.property_id || null,
    service: v.service || null,
    start_time: v.start_time || null,
    end_time: v.end_time || null,
    instagram_id: v.instagram_id || null,
    positions: v.placements === "manual" ? v.positions : [],
    // Housing ads cannot narrow the age (Meta rule): the range is only sent otherwise.
    age_min: !v.housing && v.age_min ? Number(v.age_min) : null,
    age_max: !v.housing && v.age_max ? Number(v.age_max) : null,
    location: v.location.type === "radius"
      ? { type: "radius", latitude: Number(v.location.latitude), longitude: Number(v.location.longitude), radius_km: Number(v.location.radius_km) }
      : v.location.type === "city"
        ? { type: "city", city_key: v.location.city_key, city_name: v.location.city_name, radius_km: v.location.radius_km ? Number(v.location.radius_km) : null }
        : { type: "country", country: v.location.country },
    creative: Object.fromEntries(Object.entries(v.creative).filter(([key, value]) => {
      if (value === "") return false;
      // A Social Studio / Page post, or an existing ad, already carries its media.
      if (v.creative.source !== "upload" && ["media_type", "image_url", "video_url", "thumbnail_url"].includes(key)) return false;
      if (v.creative.source !== "existing_ads" && key === "source_ad_ids") return false;
      if (v.creative.source === "existing_ads" && ["object_story_id", "message", "title", "description"].includes(key)) return false;
      if (v.creative.source === "upload" && key === "object_story_id") return false;
      return true;
    })),
  };
  return api.post<CampaignRow>(`${BASE}/campaigns`, body);
};
type StatusResult = { campaign?: CampaignRow; request?: ChangeRequest };
export const setCampaignStatus = (id: number, status: "ACTIVE" | "PAUSED", confirm_budget_cents?: number) =>
  api.patch<StatusResult>(`${BASE}/campaigns/${id}/status`, { status, confirm_budget_cents });
export const setCampaignBudget = (id: number, budget_cents: number, confirm_budget_cents?: number) =>
  api.patch<StatusResult>(`${BASE}/campaigns/${id}/budget`, { budget_cents, confirm_budget_cents });
export const setAllocation = (id: number, values: { allocation: string; property_id?: number | null; service?: string | null }) =>
  api.patch<CampaignRow>(`${BASE}/campaigns/${id}/allocation`, values);
export const duplicateCampaign = (id: number) => api.post<{ copied_campaign_id: string | null }>(`${BASE}/campaigns/${id}/duplicate`, {});
export const getCampaign = (id: number) => api.get<{ campaign: CampaignRow; adsets: unknown[]; ads: { id: number; name: string; status: string; effective_status: string | null; thumbnail_url: string | null; body: string | null; rejection_reasons: string[] }[] }>(`${BASE}/campaigns/${id}`);
export const setAdStatus = (id: number, status: "ACTIVE" | "PAUSED") => api.patch<unknown>(`${BASE}/ads/${id}/status`, { status });
export const duplicateAd = (id: number) => api.post<unknown>(`${BASE}/ads/${id}/duplicate`, {});
export const getRequests = () => api.get<ChangeRequest[]>(`${BASE}/requests`);
export const decideRequest = (id: number, approve: boolean, confirm_budget_cents?: number) =>
  api.post<ChangeRequest>(`${BASE}/requests/${id}/decide`, { approve, confirm_budget_cents });

export const getProspectMeta = () => api.get<ProspectMeta>(`${BASE}/prospects/meta`);
export const listProspects = (f: AdsFilters & { status?: string; attribution?: string; search?: string; page?: number; per_page?: number }) =>
  api.get<{ items: Prospect[]; pagination: Pagination }>(`${BASE}/prospects?${query(f)}`);
export const getProspect = (id: number) => api.get<Prospect>(`${BASE}/prospects/${id}`);
export const getConversationProspect = (conversationId: number) => api.get<Prospect | null>(`${BASE}/conversations/${conversationId}/prospect`);
export const listCallLeads = (f: { tab: CallTab; assigned?: string; search?: string; page?: number }) => api.get<CallLeadList>(`${BASE}/call-leads?${query(f)}`);
export const assignCallLeads = (ids: number[], user_id: number | null) => api.post<{ updated: number }>(`${BASE}/call-leads/assign`, { ids, user_id });
export const recordCallOutcome = (id: number, values: { outcome: CallOutcome; callback_at?: string; disqualification_reason?: string; comment?: string }) =>
  api.post<Prospect>(`${BASE}/call-leads/${id}/outcome`, values);
export const qualifyProspect = (id: number, values: Record<string, unknown>) => api.put<Prospect>(`${BASE}/prospects/${id}`, values);
