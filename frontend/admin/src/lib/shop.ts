import { api } from "@/lib/api";

export type Brand = "fertiman" | "biofert";
export const BRANDS: { id: Brand; label: string }[] = [
  { id: "fertiman", label: "Fertiman" },
  { id: "biofert", label: "Biofert" },
];

export type OrderStatus = "nouveau" | "injoignable" | "confirme" | "annule" | "envoye" | "livre" | "retour";

export const ORDER_STATUSES: { id: OrderStatus; label: string; tone: "success" | "warning" | "error" | "info" | "neutral" | "gold" }[] = [
  { id: "nouveau", label: "Nouvelles", tone: "gold" },
  { id: "injoignable", label: "Injoignable", tone: "warning" },
  { id: "confirme", label: "Confirmées", tone: "info" },
  { id: "envoye", label: "Envoyées (Ameex)", tone: "neutral" },
  { id: "livre", label: "Livrées", tone: "success" },
  { id: "retour", label: "Retour", tone: "error" },
  { id: "annule", label: "Annulées", tone: "error" },
];

export interface OrderItem {
  label: string;
  qty: number;
  price_mad: number;
}

export interface ShopOrder {
  id: number;
  brand: Brand;
  source: "whatsapp" | "site" | "staff" | "other";
  status: OrderStatus;
  customer_name: string | null;
  phone: string;
  city: string | null;
  address: string | null;
  items: OrderItem[] | null;
  total_mad: number;
  notes: string | null;
  ameex_code: string | null;
  conversation_id: number | null;
  assigned_to: number | null;
  assignee?: { id: number; name: string } | null;
  attribution: Record<string, string> | null;
  call_attempts: number;
  created_at: string;
  status_changed_at: string | null;
}

export interface OrderFilters {
  status?: OrderStatus;
  brand?: Brand;
  q?: string;
  from?: string;
  to?: string;
  page?: number;
}

function qs(params: Record<string, string | number | undefined>): string {
  const p = new URLSearchParams();
  Object.entries(params).forEach(([k, v]) => {
    if (v !== undefined && v !== "") p.set(k, String(v));
  });
  const s = p.toString();
  return s ? `?${s}` : "";
}

export async function listOrders(f: OrderFilters) {
  const env = await api.getWithMeta<ShopOrder[]>(`/api/v1/shop/orders${qs({ ...f })}`);
  return { orders: env.data, meta: env.meta as { current_page: number; last_page: number; total: number } };
}

export function orderCounts(f: { brand?: Brand; from?: string; to?: string }) {
  return api.get<Record<OrderStatus, { label: string; count: number; mad: number }>>(`/api/v1/shop/orders/counts${qs(f)}`);
}

export function updateOrder(id: number, values: Partial<Pick<ShopOrder, "status" | "customer_name" | "phone" | "city" | "address" | "items" | "notes" | "ameex_code">>) {
  return api.patch<ShopOrder>(`/api/v1/shop/orders/${id}`, values);
}

export function createOrder(values: { brand: Brand; phone: string; customer_name?: string; city?: string; address?: string; items?: OrderItem[]; notes?: string }) {
  return api.post<ShopOrder>(`/api/v1/shop/orders`, values);
}

export interface ShopPack {
  code: string;
  label: string;
  price_mad: number;
  details: string;
}

export interface ShopBotSettings {
  brand: Brand;
  label: string;
  ai_enabled: boolean;
  ai_model: string;
  ai_cap_mad: number;
  ai_scope: "meta" | "all";
  instructions: string;
  catalog: ShopPack[];
  models: Record<string, string>;
  claude_configured: boolean;
  numbers: { id: number; display_phone: string | null; label: string | null }[];
  month: { spent_mad: number; replies: number; voice_notes: number; conversations: number };
}

export function getShopBot(brand: Brand) {
  return api.get<ShopBotSettings>(`/api/v1/whatsapp/shop-bot/${brand}`);
}

export function updateShopBot(brand: Brand, values: Partial<Pick<ShopBotSettings, "ai_enabled" | "ai_model" | "ai_cap_mad" | "ai_scope" | "instructions" | "catalog">>) {
  return api.put<ShopBotSettings>(`/api/v1/whatsapp/shop-bot/${brand}`, values);
}
