import { AR_VALUES, DATE_FIELDS, LINE_AR, LINE_FR, PARTY_FULL, PARTY_SHORT, TEMPLATES, type ContractLanguage, type ContractTemplate } from "./templates";

export type ContractValues = Record<string, string>;

export interface AgencySettings {
  agency_name: string;
  agency_address: string;
  agency_phone: string;
  rc: string;
  ice: string;
  if: string;
  patente: string;
  cndp?: string;
  /** "1": rental guests give their ID number and a copy online. */
  stay_identity?: string;
  default_sale_fee: string;
  default_management_fee: string;
  /** Data URL of the official stamp + signature, printed in the agency box. */
  agency_stamp?: string;
}

export const DOTS = "……………";

export function templateById(id: string): ContractTemplate {
  return TEMPLATES.find((t) => t.id === id) ?? TEMPLATES[0];
}

export function formatDate(value: string): string {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  return match ? `${match[3]}/${match[2]}/${match[1]}` : value;
}

export function fill(text: string, values: ContractValues, arabic = false): string {
  return text.replace(/\{(\w+)\}/g, (_, key: string) => {
    const raw = (values[key] ?? "").trim();
    if (!raw) return DOTS;
    const shown = DATE_FIELDS.has(key) ? formatDate(raw) : raw;
    return arabic && AR_VALUES[shown] ? AR_VALUES[shown] : shown;
  });
}

export function parseNumber(value: string | undefined): number {
  return Number(String(value ?? "").replace(/[\s  ]/g, "").replace(",", ".").replace(/[^\d.-]/g, "")) || 0;
}

export function formatMad(amount: number): string {
  return `${Math.round(amount).toLocaleString("fr-FR").replace(/ /g, " ")} DH`;
}

/** Honoraires: the montant if typed, else prix x %. */
export function computedFee(values: ContractValues): number {
  return parseNumber(values.montant) || (parseNumber(values.prix) * parseNumber(values.commission)) / 100;
}

export interface SheetParty { label: string; lines: string[] }
export interface SheetArticle { hfr: string; fr: string; har: string; ar: string }

export interface ContractSheetModel {
  dir: "ltr" | "rtl";
  title: string;
  title2: string;
  law: string;
  between: string;
  parties: SheetParty[];
  articles: SheetArticle[];
  done: string;
  sigs: { slot: string; label: string; hint: string }[];
  showFr: boolean;
  showAr: boolean;
  bilingual: boolean;
}

export function buildSheet(template: ContractTemplate, values: ContractValues, lang: ContractLanguage, agencyName: string): ContractSheetModel {
  const keys = template.shortParties ? PARTY_SHORT : PARTY_FULL;
  const pick = (fr: string, ar: string) => (lang === "fr" ? fr : lang === "ar" ? ar : `${fr} · ${ar}`);
  const parties: SheetParty[] = template.parties.map((p) => ({
    label: pick(p.fr, p.ar),
    lines: keys.map((k) => `${lang === "ar" ? LINE_AR[k] : LINE_FR[k]} : ${fill(`{${p.slot}_${k}}`, values, lang === "ar")}`),
  }));
  if (template.parties.length === 1) {
    parties.push({
      label: pick("L’agence", "الوكالة"),
      lines: [agencyName, `${lang === "ar" ? "ممثلة في" : "Représentée par"} : ${fill("{agent}", values)}`],
    });
  }
  const doneFr = fill("Fait à {lieu}, le {date_acte}, en deux exemplaires originaux.", values);
  const doneAr = fill("حرر ب{lieu} بتاريخ {date_acte} في نظيرين أصليين.", values, true);
  const sigs = template.parties.map((p) => ({ slot: p.slot as string, label: lang === "ar" ? p.ar : p.fr, hint: lang === "ar" ? "قرئ وصودق عليه" : "Lu et approuvé" }));
  sigs.push({ slot: "agency", label: lang === "ar" ? "الوكالة" : "L’agence", hint: lang === "ar" ? "الطابع والتوقيع" : "Cachet et signature" });

  return {
    dir: lang === "ar" ? "rtl" : "ltr",
    title: lang === "ar" ? template.ar : template.name.toUpperCase(),
    title2: lang === "bi" ? template.ar : "",
    law: template.law,
    between: pick("Entre les soussignés :", "بين الموقعين أسفله:"),
    parties,
    articles: template.arts.map((a) => ({ hfr: a[0], fr: fill(a[1], values), har: a[2], ar: fill(a[3], values, true) })),
    done: lang === "fr" ? doneFr : lang === "ar" ? doneAr : `${doneFr}  ·  ${doneAr}`,
    sigs,
    showFr: lang !== "ar",
    showAr: lang !== "fr",
    bilingual: lang === "bi",
  };
}
