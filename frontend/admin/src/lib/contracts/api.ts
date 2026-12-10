import { api } from "@/lib/api";
import type { AgencySettings, ContractValues } from "./render";
import type { ContractLanguage } from "./templates";

const BASE = "/api/v1/contracts";

export type ContractStatus = "draft" | "printed" | "pending" | "signed" | "expired" | "cancelled";
export type SignChannel = "whatsapp" | "instagram" | "sms" | "link";

export interface ContractSignerInfo {
  id: number;
  slot: "p1" | "p2";
  name: string | null;
  phone: string | null;
  channel: SignChannel | null;
  sent_at: string | null;
  expires_at: string | null;
  opened_at: string | null;
  open_count: number;
  signed_at: string | null;
  has_identity_back: boolean;
  signature: string | null;
}

export interface ContractRecord {
  id: number;
  reference: string;
  verification_code: string;
  template: string;
  template_name: string;
  language: ContractLanguage;
  status: ContractStatus;
  property_id: number | null;
  property_title: string | null;
  commercial: { id: number; name: string } | null;
  client_name: string | null;
  amount_cents: number | null;
  starts_on: string | null;
  ends_on: string | null;
  printed_at: string | null;
  signed_at: string | null;
  signed_via: "online" | "paper" | null;
  has_scan: boolean;
  finance_entry_id: number | null;
  created_at: string;
  signers: ContractSignerInfo[];
  data?: ContractValues;
}

export interface ContractAlert {
  key: string;
  level: "red" | "orange" | "blue";
  kind: string;
  title: string;
  detail: string;
  contract_id: number;
  reference: string;
}

export interface ContractStats {
  month: string;
  total: number;
  previous_total: number;
  signed: number;
  signed_online: number;
  pending: number;
  expired: number;
  fees_cents: number;
  by_commercial: { name: string; count: number; signed: number; fees_cents: number }[];
  by_template: { template: string; name: string; count: number }[];
}

export interface ContractOptions {
  settings: AgencySettings;
  commercials: { id: number; name: string }[];
  can_manage: boolean;
}

export interface DossierSummary { property_id: number; title: string; contracts: number; documents: number }
export interface DossierDetail {
  property_id: number;
  title: string;
  kind: "vente" | "location";
  parties: { label: string; name: string }[];
  expected: { category: string; label: string; received: boolean }[];
  documents: { id: number; category: string; label: string; mime: string | null; size: number; contract_id: number | null; created_at: string }[];
  contracts: { id: number; reference: string; template: string; template_name: string; status: ContractStatus; created_at: string }[];
}

export interface Pagination { current_page: number; last_page: number; total: number }

export async function listContracts(params: { status?: string; template?: string; search?: string; signing?: boolean; page?: number } = {}) {
  const query = new URLSearchParams();
  if (params.status) query.set("status", params.status);
  if (params.template) query.set("template", params.template);
  if (params.search) query.set("search", params.search);
  if (params.signing) query.set("signing", "1");
  query.set("page", String(params.page ?? 1));
  const envelope = await api.getWithMeta<ContractRecord[]>(`${BASE}?${query.toString()}`);
  return { contracts: envelope.data, pagination: (envelope.meta?.pagination as Pagination) ?? { current_page: 1, last_page: 1, total: envelope.data.length } };
}

export const getContract = (id: number) => api.get<ContractRecord>(`${BASE}/${id}`);
export const createContract = (body: { template: string; language: ContractLanguage; data: ContractValues; property_id?: number | null; commercial_id?: number | null }) =>
  api.post<ContractRecord>(BASE, body);
export const updateContract = (id: number, body: { language?: ContractLanguage; data?: ContractValues; property_id?: number | null; commercial_id?: number | null }) =>
  api.put<ContractRecord>(`${BASE}/${id}`, body);
export const deleteContract = (id: number) => api.delete<null>(`${BASE}/${id}`);
export const markPrinted = (id: number) => api.post<ContractRecord>(`${BASE}/${id}/printed`);
export const sendForSignature = (id: number, body: { slot: string; channel: SignChannel; phone?: string }) =>
  api.post<{ url: string; phone: string | null; contract: ContractRecord }>(`${BASE}/${id}/send`, body);
export function uploadScan(id: number, file: File) {
  const form = new FormData();
  form.append("file", file);
  return api.postForm<ContractRecord>(`${BASE}/${id}/scan`, form);
}
export const getAlerts = () => api.get<ContractAlert[]>(`${BASE}/alerts`);
export const getStats = (month: string) => api.get<ContractStats>(`${BASE}/stats?month=${month}`);
export const getOptions = () => api.get<ContractOptions>(`${BASE}/options`);
export const saveSettings = (body: Partial<AgencySettings>) => api.put<AgencySettings>(`${BASE}/settings`, body);
export const listDossiers = () => api.get<DossierSummary[]>(`${BASE}/dossiers`);
export const getDossier = (propertyId: number) => api.get<DossierDetail>(`${BASE}/dossiers/${propertyId}`);
export function uploadDossierDocument(propertyId: number, body: { label: string; category: string; file: File }) {
  const form = new FormData();
  form.append("label", body.label);
  form.append("category", body.category);
  form.append("file", body.file);
  return api.postForm<{ id: number }>(`${BASE}/dossiers/${propertyId}/documents`, form);
}
export const deleteDossierDocument = (id: number) => api.delete<null>(`${BASE}/documents/${id}`);

/** Opens a protected file (scan, CIN photo, document) in a new tab with the session cookie. */
export async function openProtectedFile(path: string): Promise<void> {
  const tab = window.open("", "_blank");
  const response = await fetch(path, { credentials: "include" });
  if (!response.ok) {
    tab?.close();
    throw new Error("Fichier introuvable.");
  }
  const url = URL.createObjectURL(await response.blob());
  if (tab) tab.location.href = url;
  else window.location.href = url;
}

export const scanUrl = (id: number) => `${BASE}/${id}/scan`;
export const signerFileUrl = (id: number, signerId: number, file: "identity-front" | "identity-back") => `${BASE}/${id}/signers/${signerId}/${file}`;
export const documentUrl = (id: number) => `${BASE}/documents/${id}`;

// Client side (no session).
export interface PublicSigning {
  reference: string;
  verification_code: string;
  template: string;
  template_name: string;
  language: ContractLanguage;
  status: ContractStatus;
  data: ContractValues;
  settings: AgencySettings;
  created_at: string;
  signer: { slot: "p1" | "p2"; name: string | null; signed_at: string | null; expires_at: string };
  signatures: { slot: string; name: string | null; signed_at: string | null; signature: string | null }[];
}
export const getSigning = (token: string) => api.get<PublicSigning>(`/api/v1/public/contracts/sign/${token}`);
export const submitSigning = (token: string, form: FormData) => api.postForm<PublicSigning>(`/api/v1/public/contracts/sign/${token}`, form);

export interface PublicVerification {
  reference: string;
  template_name: string;
  status: ContractStatus;
  created_at: string;
  signed_at: string | null;
  signed_via: string | null;
  parties: { label: string; name: string | null }[];
  agency: string;
}
export const verifyContract = (code: string) => api.get<PublicVerification>(`/api/v1/public/contracts/verify/${code}`);

export const STATUS_LABELS: Record<ContractStatus, string> = {
  draft: "Brouillon",
  printed: "Imprimé",
  pending: "En attente de signature",
  signed: "Signé",
  expired: "Lien expiré",
  cancelled: "Annulé",
};
