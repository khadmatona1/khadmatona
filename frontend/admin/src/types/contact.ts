export type ClientContactType = "buyer" | "seller" | "tenant" | "landlord";
export type PartnerContactType = "agency" | "broker" | "promoter";
export type ContactType = ClientContactType | PartnerContactType;

export const CLIENT_CONTACT_TYPES: ClientContactType[] = ["buyer", "seller", "tenant", "landlord"];
export const PARTNER_CONTACT_TYPES: PartnerContactType[] = ["agency", "broker", "promoter"];
export const CONTACT_TYPES: ContactType[] = [...CLIENT_CONTACT_TYPES, ...PARTNER_CONTACT_TYPES];

export type ContactCategory = "client" | "partner";

export function isPartnerType(type: ContactType): type is PartnerContactType {
  return (PARTNER_CONTACT_TYPES as ContactType[]).includes(type);
}

export interface Contact {
  id: number;
  type: ContactType;
  is_partner?: boolean;
  name: string;
  company_name: string | null;
  email: string | null;
  phone: string | null;
  whatsapp: string | null;
  instagram: string | null;
  city: string | null;
  address: string | null;
  notes: string | null;
  commercial_id: number | null;
  commercial_name: string | null;
  created_at: string;
  updated_at: string;
}

export interface ContactFormValues {
  type: ContactType;
  name: string;
  company_name: string;
  email: string;
  phone: string;
  whatsapp: string;
  instagram: string;
  city: string;
  address: string;
  notes: string;
}

/** wa.me link from a Moroccan number (06…/07…/+212…), or null if unusable. */
export function whatsappLink(raw: string | null | undefined): string | null {
  if (!raw) return null;
  let digits = raw.replace(/\D/g, "");
  if (digits.startsWith("00")) digits = digits.slice(2);
  if (digits.startsWith("0") && digits.length === 10) digits = `212${digits.slice(1)}`;
  if (digits.length < 9) return null;
  return `https://wa.me/${digits}`;
}

/** instagram.com link from "@handle", "handle" or a full URL. */
export function instagramLink(raw: string | null | undefined): string | null {
  if (!raw) return null;
  const value = raw.trim();
  if (/^https?:\/\//i.test(value)) return value;
  const handle = value.replace(/^@/, "").replace(/^(www\.)?instagram\.com\//i, "").replace(/\/+$/, "");
  return handle ? `https://instagram.com/${handle}` : null;
}
