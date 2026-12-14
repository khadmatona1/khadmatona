import { api } from "@/lib/api";

const BASE = "/api/v1/whatsapp/lead-bot";

export interface LeadBotText {
  key: string;
  label: string;
  help: string;
  default: string;
  value: string;
  customized: boolean;
}

export interface LeadBotSettings {
  enabled: boolean;
  hours: "always" | "evening";
  office_opens: number;
  office_closes: number;
  texts: LeadBotText[];
  max_length: number;
  pdf: { name: string; size: number; url: string } | null;
  pdf_send: boolean;
  pdf_caption: string | null;
  ai: LeadBotAi;
}

export interface LeadBotAi {
  enabled: boolean;
  configured: boolean;
  voice_configured: boolean;
  model: string;
  models: { id: string; label: string }[];
  cap_mad: number;
  spent_mad: number;
  month: { replies: number; voice_notes: number };
  scope: "meta" | "all";
  instructions: string | null;
  max_instructions: number;
  voice_replies: boolean;
  voice_id: string | null;
  voices: { id: string; name: string }[];
}

export interface LeadBotUpdate {
  enabled?: boolean;
  hours?: "always" | "evening";
  texts?: Record<string, string>;
  pdf_send?: boolean;
  pdf_caption?: string | null;
  ai_enabled?: boolean;
  ai_model?: string;
  ai_cap_mad?: number;
  ai_scope?: "meta" | "all";
  ai_instructions?: string | null;
  ai_voice_replies?: boolean;
  ai_voice_id?: string | null;
}

export function getLeadBot(): Promise<LeadBotSettings> {
  return api.get<LeadBotSettings>(BASE);
}

export function updateLeadBot(values: LeadBotUpdate): Promise<LeadBotSettings> {
  return api.put<LeadBotSettings>(BASE, values);
}

export function uploadLeadBotPdf(file: File): Promise<LeadBotSettings> {
  const body = new FormData();
  body.append("file", file);
  return api.postForm<LeadBotSettings>(`${BASE}/pdf`, body);
}

export function deleteLeadBotPdf(): Promise<LeadBotSettings> {
  return api.delete<LeadBotSettings>(`${BASE}/pdf`);
}
