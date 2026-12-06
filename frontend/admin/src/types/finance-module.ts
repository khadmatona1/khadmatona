import type { Pagination } from "@/types/property";

export type ExpenseScope = "general" | "property";
export type FundingSource = "advance" | "personal" | "agency";
export type ChargedParty = "agency" | "owner" | "tenant";
export type PaymentMethod = "cash" | "transfer" | "card" | "other";
export type OperationStatus = "pending" | "validated" | "rejected";
export type ContractType = "management" | "lease" | "sublease" | "other";
export type AdvanceType = "advance" | "return" | "reimbursement";

export interface Period {
  from: string;
  to: string;
}

export interface Expense {
  id: number;
  reference: string | null;
  scope: ExpenseScope;
  property_id: number | null;
  property_title: string | null;
  contract_type: ContractType | null;
  category_id: number;
  category: string | null;
  category_slug: string | null;
  paid_by: number;
  paid_by_name: string | null;
  paid_on: string;
  label: string;
  amount: number; // cents
  payment_method: PaymentMethod;
  funding_source: FundingSource;
  charged_to: ChargedParty;
  rebillable: boolean;
  rebill_status: "none" | "pending" | "done";
  status: OperationStatus;
  validated_by_name: string | null;
  validated_at: string | null;
  has_receipt: boolean;
  receipt_name: string | null;
  notes: string | null;
  created_by: number;
}

export interface ExpenseList {
  items: Expense[];
  total_amount: number;
  pagination: Pagination;
}

export interface ExpenseFilters {
  search?: string;
  from?: string;
  to?: string;
  scope?: string;
  category_id?: string;
  paid_by?: string;
  property_id?: string;
  funding_source?: string;
  charged_to?: string;
  status?: string;
  sort?: string;
  page?: number;
  per_page?: number;
}

export interface ExpenseCategory {
  id: number;
  name: string;
  slug: string;
  is_active: boolean;
}

export interface ExpenseOptions {
  categories: ExpenseCategory[];
  collaborators: { id: number; name: string }[];
  all_collaborators: { id: number; name: string }[];
  properties: { id: number; title: string; contract_type: ContractType | null; commission_rate: number | null }[];
  can_manage: boolean;
}

export interface ExpenseValues {
  scope: ExpenseScope;
  property_id: string;
  category_id: string;
  paid_by: string;
  paid_on: string;
  label: string;
  amount: string;
  payment_method: PaymentMethod;
  funding_source: FundingSource;
  charged_to: ChargedParty;
  rebillable: boolean;
  notes: string;
}

export interface Advance {
  id: number;
  reference: string | null;
  type: AdvanceType;
  user_id: number;
  user_name: string | null;
  counterparty_id: number | null;
  counterparty_name: string | null;
  amount: number;
  occurred_on: string;
  payment_method: PaymentMethod;
  status: OperationStatus;
  validated_by_name: string | null;
  notes: string | null;
}

export interface AdvanceValues {
  type: AdvanceType;
  user_id: string;
  counterparty_id: string;
  amount: string;
  occurred_on: string;
  payment_method: PaymentMethod;
  notes: string;
}

export interface CollaboratorBalance {
  id: number;
  name: string;
  email: string;
  role: string | null;
  initial_balance: number;
  advances_received: number;
  advances_given: number;
  spent_from_advances: number;
  personal_expenses: number;
  agency_paid_expenses: number;
  total_expenses: number;
  reimbursed: number;
  available: number;
  to_reimburse: number;
  consumed_percent: number | null;
  overrun: boolean;
}

export interface CollaboratorTransaction {
  date: string;
  kind: AdvanceType | "expense";
  reference: string | null;
  label: string;
  detail: string | null;
  source: FundingSource | null;
  status: OperationStatus;
  amount: number;
}

export interface ChartPoint {
  label: string;
  value: number;
}

export interface FinanceOverview {
  from: string;
  to: string;
  kpis: {
    advances_distributed: number;
    expenses_total: number;
    collaborators_available: number;
    general_expenses: number;
    property_expenses: number;
    rebill_owner: number;
    rebill_tenant: number;
    reimbursements_due: number;
    apartments_profit: number;
    apartments_margin: number | null;
    pending_expenses: number;
    pending_advances: number;
  };
  collaborators: CollaboratorBalance[];
  charts: {
    by_category: ChartPoint[];
    by_collaborator: ChartPoint[];
    by_property: ChartPoint[];
    advances: { consumed: number; available: number };
    trend: { month: string; general: number; property: number; profit: number }[];
  };
}

export type ChargeBuckets = Record<"owner_rent" | "platform_fees" | "utilities" | "internet" | "cleaning" | "accessories" | "maintenance" | "repairs" | "other", number>;

export interface PropertyProfit {
  property_id: number;
  title: string;
  cover_image: string | null;
  owner_contact_id: number | null;
  owner_name: string | null;
  contract_type: ContractType;
  case: "A" | "B";
  commission_rate: number;
  monthly_owner_rent: number;
  is_active: boolean;
  reservations: number;
  nights: number;
  revenue: number;
  platform_fees: number;
  net_revenue: number;
  collected: number;
  outstanding: number;
  commission: number;
  agency_revenue: number;
  agency_charges: ChargeBuckets;
  agency_charges_total: number;
  owner_charges: ChargeBuckets;
  owner_charges_total: number;
  tenant_rebill: number;
  profit: number;
  margin: number | null;
  owner_due: number;
}

export interface MonthlyProfit {
  month: string;
  revenue: number;
  charges: number;
  profit: number;
}

export interface ProfitabilityReport {
  properties: PropertyProfit[];
  totals: { revenue: number; agency_revenue: number; commission: number; agency_charges_total: number; owner_charges_total: number; profit: number; owner_due: number; outstanding: number; margin: number | null };
  monthly: MonthlyProfit[];
}

export interface OwnerStatement {
  owner_contact_id: number;
  owner_name: string | null;
  properties: { property_id: number; title: string; contract_type: ContractType; case: "A" | "B"; commission_rate: number; revenue: number; platform_fees: number; commission: number; owner_rent: number; owner_charges: number; owner_due: number }[];
  revenue: number;
  platform_fees: number;
  commission: number;
  owner_rent: number;
  owner_charges: number;
  advanced_by_agency: number;
  owner_refunds: number;
  payouts: number;
  net_due: number;
  payments: { id: number; type: "payout" | "owner_refund"; amount: number; paid_on: string; property_id: number | null; payment_method: PaymentMethod; notes: string | null }[];
}
