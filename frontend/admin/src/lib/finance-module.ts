import { api } from "@/lib/api";
import type {
  Advance, AdvanceValues, CollaboratorBalance, CollaboratorTransaction, Expense, ExpenseCategory, ExpenseFilters, ExpenseList,
  ExpenseOptions, ExpenseValues, FinanceOverview, MonthlyProfit, OwnerStatement, Period, ProfitabilityReport, PropertyProfit,
} from "@/types/finance-module";
import type { Pagination } from "@/types/property";

const BASE = "/api/v1/finance";

function query(params: Record<string, string | number | undefined | null>): string {
  const search = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && value !== "") search.set(key, String(value));
  }
  return search.toString();
}

export type TeamFunnelRow = {
  user_id: number | null;
  name: string | null;
  leads: number;
  leads_closed: number;
  conversations: number;
  visits: number;
  visits_done: number;
  contracts: number;
  contracts_signed: number;
  fees_cents: number;
  commissions_cents: number;
};
export type TeamFunnel = { rows: TeamFunnelRow[]; totals: Omit<TeamFunnelRow, "user_id" | "name"> };
export const getTeamFunnel = (period: Period) => api.get<TeamFunnel>(`${BASE}/team-funnel?${query({ ...period })}`);
export const getOverview = (period: Period) => api.get<FinanceOverview>(`${BASE}/overview?${query({ ...period })}`);
export const getCollaborators = (period: Period) => api.get<CollaboratorBalance[]>(`${BASE}/collaborators?${query({ ...period })}`);
export const getCollaborator = (id: number, period: Period) =>
  api.get<{ balance: CollaboratorBalance; transactions: CollaboratorTransaction[] }>(`${BASE}/collaborators/${id}?${query({ ...period })}`);

export const listExpenses = (filters: ExpenseFilters) => api.get<ExpenseList>(`${BASE}/expenses?${query({ ...filters })}`);
export const getExpenseOptions = (search = "") => api.get<ExpenseOptions>(`${BASE}/expense-options?${query({ search })}`);

function expenseForm(values: ExpenseValues, receipt: File | null): FormData {
  const form = new FormData();
  for (const [key, value] of Object.entries(values)) {
    if (key === "property_id" && values.scope === "general") continue;
    form.append(key, typeof value === "boolean" ? (value ? "1" : "0") : String(value ?? ""));
  }
  if (receipt) form.append("receipt", receipt);
  return form;
}

export const createExpense = (values: ExpenseValues, receipt: File | null) => api.postForm<Expense>(`${BASE}/expenses`, expenseForm(values, receipt));
export async function updateExpense(id: number, values: ExpenseValues, receipt: File | null): Promise<Expense> {
  const { property_id, rebillable, ...rest } = values;
  const saved = await api.put<Expense>(`${BASE}/expenses/${id}`, { ...rest, rebillable, property_id: values.scope === "general" ? null : property_id });
  if (!receipt) return saved;
  const form = new FormData();
  form.append("receipt", receipt);
  return api.postForm<Expense>(`${BASE}/expenses/${id}/receipt`, form);
}
export const setExpenseStatus = (id: number, status: string) => api.patch<Expense>(`${BASE}/expenses/${id}/status`, { status });
export const setExpenseRebill = (id: number, rebill_status: "pending" | "done") => api.patch<Expense>(`${BASE}/expenses/${id}/rebill`, { rebill_status });
export const deleteExpense = (id: number) => api.delete<void>(`${BASE}/expenses/${id}`);
export const receiptUrl = (id: number) => `${BASE}/expenses/${id}/receipt`;

export const listAdvances = (params: { type?: string; status?: string; user_id?: string; from?: string; to?: string; page?: number; per_page?: number }) =>
  api.get<{ items: Advance[]; pagination: Pagination }>(`${BASE}/advances?${query(params)}`);
export const saveAdvance = (values: AdvanceValues, id?: number) => {
  const body = { ...values, counterparty_id: values.counterparty_id || null };
  return id ? api.put<Advance>(`${BASE}/advances/${id}`, body) : api.post<Advance>(`${BASE}/advances`, body);
};
export const setAdvanceStatus = (id: number, status: string) => api.patch<Advance>(`${BASE}/advances/${id}/status`, { status });
export const deleteAdvance = (id: number) => api.delete<void>(`${BASE}/advances/${id}`);

export const getProfitability = (period: Period) => api.get<ProfitabilityReport>(`${BASE}/profitability?${query({ ...period })}`);
export const getPropertyProfit = (propertyId: number, period: Period) =>
  api.get<{ property: PropertyProfit | null; monthly: MonthlyProfit[] }>(`${BASE}/profitability/${propertyId}?${query({ ...period })}`);
export const getOwnerStatements = (period: Period, ownerId?: number) =>
  api.get<OwnerStatement[]>(`${BASE}/owner-statements?${query({ ...period, owner_contact_id: ownerId })}`);
export const saveOwnerPayment = (values: { owner_contact_id: number; property_id?: number | null; type: "payout" | "owner_refund"; amount: string; paid_on: string; payment_method?: string; notes?: string }) =>
  api.post<unknown>(`${BASE}/owner-payments`, values);
export const deleteOwnerPayment = (id: number) => api.delete<void>(`${BASE}/owner-payments/${id}`);

export const createCategory = (name: string) => api.post<ExpenseCategory>(`${BASE}/categories`, { name });
export const updateCategory = (id: number, values: { name: string; is_active: boolean }) => api.put<ExpenseCategory>(`${BASE}/categories/${id}`, values);
