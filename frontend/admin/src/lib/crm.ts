import type { CrmStatus, RemindMode } from "@/types/whatsapp";

/** The CRM tabs, in pipeline order, with their colour (validated mockup). */
export const CRM_STATUSES: { value: CrmStatus; label: string; hint: string; color: string; soft: string }[] = [
  { value: "nouveau", label: "Nouveau message", hint: "À répondre", color: "#2563EB", soft: "#EFF6FF" },
  { value: "pas_de_reponse_1", label: "Pas de réponse 1", hint: "1er appel sans réponse", color: "#E11D48", soft: "#FFF1F2" },
  { value: "pas_de_reponse_2", label: "Pas de réponse 2", hint: "2e appel sans réponse", color: "#BE123C", soft: "#FFE4E6" },
  { value: "reporte", label: "Reporté", hint: "Rappel programmé", color: "#D97706", soft: "#FFFBEB" },
  { value: "suivi", label: "Suivi", hint: "En discussion", color: "#7C3AED", soft: "#F5F3FF" },
  { value: "qualifie", label: "Qualifié", hint: "Bon client", color: "#16A34A", soft: "#F0FDF4" },
  { value: "disqualifie", label: "Disqualifié", hint: "Déchet", color: "#52525B", soft: "#F4F4F5" },
];

export const crmStatus = (value: CrmStatus | null | undefined) =>
  CRM_STATUSES.find((s) => s.value === value) ?? CRM_STATUSES[0];

export const REMIND_MODES: { value: RemindMode; label: string }[] = [
  { value: "veille", label: "La veille" },
  { value: "jour", label: "Le jour même (9 h)" },
  { value: "heure", label: "1 h avant" },
];

export const DISQUALIFICATION_REASONS: { value: string; label: string }[] = [
  { value: "not_interested", label: "Pas intéressé" },
  { value: "budget", label: "Budget insuffisant" },
  { value: "location", label: "Mauvaise localisation" },
  { value: "wrong_number", label: "Numéro incorrect" },
  { value: "out_of_service", label: "Demande hors service" },
  { value: "spam", label: "Spam" },
  { value: "other", label: "Autre" },
];

/** Étiquette colours (same keys as the API). */
export const QUICK_REPLY_COLORS: Record<string, string> = {
  green: "#16A34A",
  blue: "#2563EB",
  orange: "#D97706",
  purple: "#7C3AED",
  pink: "#E11D48",
  yellow: "#CA8A04",
  gray: "#52525B",
};

export { isoToMoroccoLocalInput as toLocalInput, moroccoLocalToIso as fromLocalInput, nowAsMoroccoLocalInput } from "@/lib/morocco-time";
export { moroccoDateTimeFormatter as dateTimeFormatter } from "@/lib/morocco-time";
