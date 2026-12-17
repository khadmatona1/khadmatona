import { api } from "@/lib/api";

export type ShopOrderStatus = "new" | "no_answer" | "callback" | "confirmed" | "shipped" | "delivered" | "returned" | "cancelled";

export interface ShopOrder {
  id: number;
  product: string;
  product_name: string;
  brand: string | null;
  unit_price: number;
  quantity: number;
  total: number;
  full_name: string;
  phone: string;
  city: string | null;
  address: string | null;
  status: ShopOrderStatus;
  note: string | null;
  call_attempts: number;
  handled_by_name: string | null;
  tracking: Record<string, string> | null;
  created_at: string;
  updated_at: string;
}

export interface ShopOrderList {
  orders: ShopOrder[];
  counts: Partial<Record<ShopOrderStatus, number>>;
  confirmedTotal: number;
  lastPage: number;
  total: number;
}

export async function listShopOrders(params: { status?: string; q?: string; page?: number }): Promise<ShopOrderList> {
  const qs = new URLSearchParams();
  if (params.status) qs.set("status", params.status);
  if (params.q) qs.set("q", params.q);
  if (params.page) qs.set("page", String(params.page));
  const res = await api.getWithMeta<ShopOrder[]>(`/api/v1/shop/orders?${qs}`);
  const meta = (res.meta ?? {}) as { counts?: ShopOrderList["counts"]; confirmed_total?: number; pagination?: { last_page: number; total: number } };
  return {
    orders: res.data,
    counts: Array.isArray(meta.counts) ? {} : meta.counts ?? {},
    confirmedTotal: meta.confirmed_total ?? 0,
    lastPage: meta.pagination?.last_page ?? 1,
    total: meta.pagination?.total ?? res.data.length,
  };
}

export function updateShopOrder(id: number, body: Partial<Pick<ShopOrder, "status" | "note" | "quantity" | "city" | "address">>): Promise<ShopOrder> {
  return api.patch<ShopOrder>(`/api/v1/shop/orders/${id}`, body);
}
