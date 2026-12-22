export type IdentityDocumentType = "cin" | "passport" | "residence_permit";

export interface StayOccupant {
  full_name: string;
  sex: "M" | "F";
  nationality: string;
  residence_country: string;
  birth_date: string;
  document_type?: IdentityDocumentType;
  identity_number?: string;
}

export interface StayContractData {
  reference: string;
  /** registration: only the guest form required by law (Airbnb stays). */
  kind: "contract" | "registration";
  status: "pending_signature" | "signed";
  agency: { name: string; address: string; phone: string; rc: string; ice: string; cndp: string };
  /** False until the CNDP authorises asking for ID numbers and copies. */
  asks_identity: boolean;
  agency_stamp: string;
  guest: { name: string; phone: string | null; email: string | null };
  stay: {
    property_title: string;
    guests_count: number;
    check_in_date: string;
    check_out_date: string;
    total_amount: number | null;
    currency: "MAD";
  };
  terms: { title: string; body: string }[];
  privacy: string;
  contract: null | {
    full_name: string;
    // Null on contracts signed before these were asked.
    sex: "M" | "F" | null;
    nationality: string;
    residence_country: string | null;
    document_type: IdentityDocumentType | null;
    identity_number: string | null;
    birth_date: string;
    birth_place: string | null;
    address: string;
    children_count: number;
    occupants: StayOccupant[];
    estimated_arrival_time: string | null;
    signed_at: string;
    signature: string | null;
  };
  expires_at: string;
}

export type StayContractFile = "identity-front" | "identity-back";

/** The same contract as the team sees it. */
export interface ReservationContract extends StayContractData {
  url: string;
  message: string;
  whatsapp_url: string | null;
  can_send: boolean;
  outdated: boolean;
  opened_at: string | null;
  whatsapp_sent_at: string | null;
  whatsapp_status: "sent" | "window_closed" | "not_configured" | "invalid_phone" | "failed" | null;
  email_sent_at: string | null;
  identity_purged_at: string | null;
  files: StayContractFile[];
}
