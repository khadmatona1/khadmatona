"use client";

import { useCallback, useEffect, useMemo, useState } from "react";
import { useSearchParams } from "next/navigation";
import { ContractSheet } from "@/components/contracts/contract-sheet";
import { useAuth } from "@/lib/auth-context";
import { ApiError } from "@/lib/api";
import { listContacts } from "@/lib/contacts";
import { listDashboardProperties } from "@/lib/properties";
import {
  createContract, deleteContract, deleteDossierDocument, documentUrl, getAlerts, getContract, getDossier, getOptions, getStats,
  listContracts, listDossiers, markPrinted, openProtectedFile, saveSettings, scanUrl, sendForSignature, signerFileUrl, STATUS_LABELS,
  updateContract, uploadDossierDocument, uploadScan,
  type ContractAlert, type ContractOptions, type ContractRecord, type ContractStats, type ContractStatus, type DossierDetail, type DossierSummary, type SignChannel,
} from "@/lib/contracts/api";
import { computedFee, formatMad, templateById, type AgencySettings, type ContractValues } from "@/lib/contracts/render";
import {
  CATEGORY_LABELS, DATE_FIELDS, LABELS, NUMBER_FIELDS, PARTY_FULL, PARTY_SHORT, SELECT_FIELDS, TEMPLATES, WIDE_FIELDS,
  type ContractCategory, type ContractLanguage, type ContractTemplate,
} from "@/lib/contracts/templates";
import type { Contact } from "@/types/contact";
import type { DashboardProperty } from "@/types/property";

// Validated palette (Dec 2026): dark + green + red, sky blue for remote signing, gold only for the brand.
const C = { dark: "#0F1714", green: "#17784A", red: "#C0362C", sky: "#0EA5E9", skySoft: "#E0F2FE", skyText: "#075985", ground: "#F2F4F1", line: "#DCE2DC", muted: "#4F5A53" };

type Tab = "lib" | "form" | "hist" | "sign" | "alerts" | "dossiers" | "stats";

const STATUS_STYLE: Record<ContractStatus, string> = {
  draft: "bg-[#E7E9EE] text-[#3B4250]",
  printed: "bg-[#0F1714] text-white",
  pending: "bg-[#E0F2FE] text-[#075985]",
  signed: "bg-[#DDF1E4] text-[#145A36]",
  expired: "bg-[#FBE3E0] text-[#8E2219]",
  cancelled: "bg-[#FBE3E0] text-[#8E2219]",
};
const CAT_STYLE: Record<ContractCategory, string> = {
  vente: "bg-[#FDEBD3] text-[#7A4507]",
  location: "bg-[#DDF1E4] text-[#145A36]",
  autres: "bg-[#E7E9EE] text-[#3B4250]",
};
const CHANNELS: { value: SignChannel; label: string }[] = [
  { value: "whatsapp", label: "WhatsApp" },
  { value: "instagram", label: "Instagram" },
  { value: "sms", label: "SMS" },
  { value: "link", label: "Copier le lien" },
];
const PROPERTY_TYPES: Record<string, string> = { appartement: "Appartement", villa: "Villa", riad: "Riad", maison: "Maison", terrain: "Terrain", bureau: "Bureau", local: "Local commercial" };

const today = () => new Date().toLocaleDateString("en-CA", { timeZone: "Africa/Casablanca" });
const fmtDate = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString("fr-FR", { timeZone: "Africa/Casablanca" }) : "—");
const fmtDateTime = (iso: string | null) => (iso ? new Date(iso).toLocaleString("fr-FR", { timeZone: "Africa/Casablanca", day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" }) : "—");
const errorText = (error: unknown) => (error instanceof ApiError ? Object.values(error.errors)[0]?.[0] ?? error.message : "Une erreur est survenue.");

function pill(active: boolean) {
  return `h-10 rounded-full px-4 text-sm transition-colors ${active ? "bg-[#0F1714] font-semibold text-white" : "text-[#26302B] hover:bg-white/70"}`;
}
function chip(active: boolean) {
  return `h-10 rounded-full border px-4 text-[13.5px] ${active ? "border-[#17784A] bg-[#17784A] font-semibold text-white" : "border-[#CBD3CC] bg-white text-[#26302B] hover:border-[#17784A]"}`;
}
const card = "rounded-2xl border border-[#DCE2DC] bg-white";
const input = "h-10 w-full min-w-0 rounded-lg border border-[#CBD3CC] bg-[#F8FAF8] px-2.5 text-sm text-[#101412] focus:border-[#17784A] focus:outline-none";

function waNumber(phone: string): string {
  let digits = phone.replace(/\D/g, "");
  if (digits.startsWith("00")) digits = digits.slice(2);
  if (digits.startsWith("0")) digits = `212${digits.slice(1)}`;
  return digits;
}

export function ContractsWorkspace() {
  const { user } = useAuth();
  const wanted = useSearchParams().get("tab");
  const [tab, setTab] = useState<Tab>(wanted && ["hist", "sign", "alerts", "dossiers", "stats"].includes(wanted) ? (wanted as Tab) : "lib");
  const [options, setOptions] = useState<ContractOptions | null>(null);
  const [alerts, setAlerts] = useState<ContractAlert[]>([]);
  const [editing, setEditing] = useState<{ templateId: string; record: ContractRecord | null } | null>(null);

  const refreshAlerts = useCallback(() => {
    getAlerts().then(setAlerts).catch(() => {});
  }, []);

  useEffect(() => {
    getOptions().then(setOptions).catch(() => {});
    refreshAlerts();
  }, [refreshAlerts]);

  const openTemplate = (templateId: string) => {
    setEditing({ templateId, record: null });
    setTab("form");
  };
  const openRecord = async (id: number) => {
    const record = await getContract(id);
    setEditing({ templateId: record.template, record });
    setTab("form");
  };
  const urgent = alerts.filter((a) => a.level !== "blue").length;
  const tabs: [Tab, string][] = [["lib", "Modèles"], ["hist", "Historique"], ["sign", "Signatures"], ["alerts", `Alertes${urgent ? ` (${urgent})` : ""}`], ["dossiers", "Dossiers"], ["stats", "Statistiques"]];

  return (
    <div className="ads-light -m-4 min-h-full bg-[#F2F4F1] p-4 text-[#101412] sm:-m-6 sm:p-6 md:-m-8 md:p-8">
      <div className="no-print mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 className="text-[28px] font-bold">Contrats</h1>
          <p className="mt-1 text-sm text-[#4F5A53]">Choisir un modèle, remplir, imprimer en A4 ou envoyer pour signature sur WhatsApp / Instagram.</p>
        </div>
        <div className="flex flex-wrap gap-1 rounded-full bg-[#E3E8E3] p-1">
          {tabs.map(([value, label]) => (
            <button key={value} type="button" onClick={() => setTab(value)} className={pill(tab === value || (value === "lib" && tab === "form"))}>
              {label}
            </button>
          ))}
        </div>
      </div>

      {tab === "lib" && <Library alerts={alerts} options={options} onOpen={openTemplate} onAlerts={() => setTab("alerts")} onSettings={(s) => setOptions((o) => (o ? { ...o, settings: s } : o))} />}
      {tab === "form" && editing && (
        <ContractEditor
          key={`${editing.templateId}-${editing.record?.id ?? "new"}`}
          template={templateById(editing.templateId)}
          initial={editing.record}
          options={options}
          userName={user?.name ?? ""}
          onBack={() => setTab("lib")}
          onChanged={refreshAlerts}
        />
      )}
      {tab === "hist" && <History onOpen={openRecord} />}
      {tab === "sign" && <Signatures onOpen={openRecord} />}
      {tab === "alerts" && <Alerts alerts={alerts} onOpen={openRecord} onRefresh={refreshAlerts} />}
      {tab === "dossiers" && <Dossiers onOpen={openRecord} />}
      {tab === "stats" && <Stats />}
    </div>
  );
}

/* ------------------------------------------------------------------ Library */

function Library({ alerts, options, onOpen, onAlerts, onSettings }: { alerts: ContractAlert[]; options: ContractOptions | null; onOpen: (id: string) => void; onAlerts: () => void; onSettings: (s: AgencySettings) => void }) {
  const [query, setQuery] = useState("");
  const [cat, setCat] = useState<"all" | ContractCategory>("all");
  const [showSettings, setShowSettings] = useState(false);
  const q = query.trim().toLowerCase();
  const cards = TEMPLATES.filter((t) => (cat === "all" || t.cat === cat) && (!q || `${t.name} ${t.desc} ${t.kw} ${t.ar}`.toLowerCase().includes(q)));
  const count = (level: string) => alerts.filter((a) => a.level === level).length;
  const missingLegal = options && !options.settings.rc && !options.settings.ice;

  return (
    <div className="no-print flex flex-col gap-5">
      {alerts.length > 0 && (
        <div className="grid grid-cols-[repeat(auto-fit,minmax(190px,1fr))] gap-3">
          <button type="button" onClick={onAlerts} className="flex flex-col items-start rounded-2xl bg-[#C0362C] px-4 py-3.5 text-white"><span className="text-[22px] font-bold">{count("red")}</span><span className="text-[13px]">alertes urgentes</span></button>
          <button type="button" onClick={onAlerts} className="flex flex-col items-start rounded-2xl bg-[#FDEBD3] px-4 py-3.5 text-[#5E3505]"><span className="text-[22px] font-bold">{count("orange")}</span><span className="text-[13px]">à surveiller</span></button>
          <button type="button" onClick={onAlerts} className="flex flex-col items-start rounded-2xl bg-[#0F1714] px-4 py-3.5 text-white"><span className="text-[22px] font-bold">{count("blue")}</span><span className="text-[13px]">révisions de loyer</span></button>
        </div>
      )}
      <div className="flex flex-wrap items-center gap-3">
        <label htmlFor="contract-search" className="sr-only">Rechercher un modèle</label>
        <input id="contract-search" type="search" value={query} onChange={(e) => setQuery(e.target.value)} placeholder="Rechercher : bail, visite, mandat, كراء، بيع…" className="h-[46px] min-w-0 flex-[1_1_320px] rounded-xl border border-[#CBD3CC] bg-white px-4 text-[15px] focus:border-[#17784A] focus:outline-none" />
        <div className="flex flex-wrap gap-2">
          {([["all", "Tous"], ["vente", "Vente"], ["location", "Location"], ["autres", "Autres"]] as const).map(([value, label]) => (
            <button key={value} type="button" className={chip(cat === value)} onClick={() => setCat(value)}>{label}</button>
          ))}
          {options?.can_manage && <button type="button" className={chip(showSettings)} onClick={() => setShowSettings((v) => !v)}>Infos de l’agence</button>}
        </div>
      </div>
      {missingLegal && options?.can_manage && !showSettings && (
        <button type="button" onClick={() => setShowSettings(true)} className="rounded-xl border border-[#E8A49C] bg-[#FBE3E0] px-4 py-3 text-left text-[13.5px] text-[#8E2219]">
          Ajoutez le RC, l’ICE et l’IF de l’agence : ils s’impriment en haut de chaque contrat. Cliquer ici.
        </button>
      )}
      {showSettings && options && <SettingsForm settings={options.settings} onSaved={(s) => { onSettings(s); setShowSettings(false); }} />}
      <div className="rounded-xl border border-[#BFD2EA] bg-[#E6EEF8] px-4 py-3 text-[13.5px] leading-relaxed text-[#1B3A5E]">
        <strong>Vente :</strong> depuis la loi 41-25 (juillet 2026), la vente et le compromis se font par acte authentique (notaire). L’agence prépare le mandat, le bon de visite, l’offre d’achat et la fiche pour le notaire.
      </div>
      <div className="grid grid-cols-[repeat(auto-fill,minmax(250px,1fr))] gap-3.5">
        {cards.map((t) => (
          <button key={t.id} type="button" onClick={() => onOpen(t.id)} className={`${card} flex min-h-[150px] flex-col gap-2 p-[18px] text-left transition-shadow hover:shadow-md`}>
            <span className="flex items-center justify-between gap-2">
              <span className={`rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold ${CAT_STYLE[t.cat]}`}>{CATEGORY_LABELS[t.cat]}</span>
              <span className="text-xs text-[#5B665F]">{t.law}</span>
            </span>
            <span className="text-base font-semibold leading-snug">{t.name}</span>
            <span className="text-[13px] leading-relaxed text-[#4F5A53]">{t.desc}</span>
            <span className="mt-auto text-[13px] font-semibold text-[#17784A]">Remplir · imprimer · faire signer →</span>
          </button>
        ))}
      </div>
      {cards.length === 0 && <p className="text-[#4F5A53]">Aucun modèle trouvé pour cette recherche.</p>}
    </div>
  );
}

/** Scales the stamp to ≤ 700 px and keeps PNG transparency, so it stays light to store and print. */
async function stampDataUrl(file: File): Promise<string> {
  const bitmap = await createImageBitmap(file);
  const scale = Math.min(1, 700 / Math.max(bitmap.width, bitmap.height));
  const canvas = document.createElement("canvas");
  canvas.width = Math.round(bitmap.width * scale);
  canvas.height = Math.round(bitmap.height * scale);
  canvas.getContext("2d")?.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
  bitmap.close();
  return canvas.toDataURL(file.type === "image/jpeg" ? "image/jpeg" : "image/png", 0.9);
}

function SettingsForm({ settings, onSaved }: { settings: AgencySettings; onSaved: (s: AgencySettings) => void }) {
  const [values, setValues] = useState(settings);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const fields: [keyof AgencySettings, string][] = [
    ["agency_name", "Nom de l’agence"], ["agency_address", "Adresse"], ["agency_phone", "Téléphone"], ["rc", "RC"], ["ice", "ICE"], ["if", "IF"], ["patente", "Patente"], ["cndp", "N° récépissé / autorisation CNDP"],
    ["default_sale_fee", "Honoraires vente par défaut (%)"], ["default_management_fee", "Commission gestion par défaut (%)"],
  ];
  return (
    <form
      className={`${card} grid gap-3 p-4 sm:grid-cols-3`}
      onSubmit={async (e) => {
        e.preventDefault();
        setBusy(true); setError("");
        try { onSaved(await saveSettings(values)); } catch (err) { setError(errorText(err)); } finally { setBusy(false); }
      }}
    >
      {fields.map(([key, label]) => (
        <label key={key} className="flex flex-col gap-1 text-[12.5px] text-[#4F5A53]">
          {label}
          <input className={input} value={values[key] ?? ""} onChange={(e) => setValues({ ...values, [key]: e.target.value })} />
        </label>
      ))}
      <label className="flex items-start gap-3 rounded-xl border border-dashed border-[#A9B5AD] p-3 text-[12.5px] text-[#4F5A53] sm:col-span-3">
        <input type="checkbox" className="mt-0.5 h-4 w-4 accent-[#17784A]" checked={values.stay_identity === "1"} onChange={(e) => setValues({ ...values, stay_identity: e.target.checked ? "1" : "0" })} />
        <span>
          <span className="block font-semibold text-[#0F1714]">Contrat de séjour : demander la pièce d’identité en ligne</span>
          Numéro et photo de la CIN ou du passeport. À cocher seulement après l’autorisation de la CNDP.
        </span>
      </label>
      <div className="flex flex-wrap items-center gap-4 rounded-xl border border-dashed border-[#A9B5AD] p-3 sm:col-span-3">
        <div className="flex h-[84px] w-[160px] items-center justify-center rounded-lg bg-white">
          {values.agency_stamp
            ? /* eslint-disable-next-line @next/next/no-img-element */ <img src={values.agency_stamp} alt="Cachet et signature" className="max-h-[78px] max-w-[150px] object-contain" />
            : <span className="text-xs text-[#4F5A53]">Aucun cachet</span>}
        </div>
        <div className="flex flex-col gap-1.5 text-[12.5px] text-[#4F5A53]">
          <span className="font-semibold text-[#0F1714]">Cachet + signature officielle</span>
          <span>Imprimés automatiquement dans la case « L’agence » de chaque contrat. PNG à fond transparent conseillé.</span>
          <div className="flex gap-2">
            <label className="cursor-pointer rounded-full bg-[#0F1714] px-4 py-1.5 font-semibold text-white">
              Choisir une image
              <input type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" onChange={async (e) => {
                const file = e.target.files?.[0];
                if (file) setValues({ ...values, agency_stamp: await stampDataUrl(file) });
              }} />
            </label>
            {values.agency_stamp && <button type="button" className="rounded-full border border-[#C0362C] px-4 py-1.5 font-semibold text-[#C0362C]" onClick={() => setValues({ ...values, agency_stamp: "" })}>Retirer</button>}
          </div>
        </div>
      </div>
      <div className="flex items-center gap-3 sm:col-span-3">
        <button type="submit" disabled={busy} className="h-10 rounded-full bg-[#17784A] px-5 font-semibold text-white disabled:opacity-60">Enregistrer</button>
        {error && <span className="text-sm text-[#8E2219]">{error}</span>}
      </div>
    </form>
  );
}

/* ------------------------------------------------------------------- Editor */

function ContractEditor({ template, initial, options, userName, onBack, onChanged }: { template: ContractTemplate; initial: ContractRecord | null; options: ContractOptions | null; userName: string; onBack: () => void; onChanged: () => void }) {
  const settings = options?.settings ?? null;
  const [record, setRecord] = useState<ContractRecord | null>(initial);
  const [values, setValues] = useState<ContractValues>(() => {
    if (initial?.data) return { ...initial.data };
    // Conciergerie: every term is typed per owner, nothing pre-filled.
    const fee = template.fields.includes("commission") && template.id !== "conciergerie" ? (template.id === "mandat_loc" ? settings?.default_management_fee : settings?.default_sale_fee) : undefined;
    return { lieu: "Marrakech", date_acte: today(), agent: userName, ...template.defaults, ...(fee ? { commission: fee.replace(".", ",") } : {}) };
  });
  const [language, setLanguage] = useState<ContractLanguage>(initial?.language ?? "fr");
  const [propertyId, setPropertyId] = useState<number | null>(initial?.property_id ?? null);
  const [commercialId, setCommercialId] = useState<number | null>(initial?.commercial?.id ?? null);
  const [properties, setProperties] = useState<DashboardProperty[]>([]);
  const [contacts, setContacts] = useState<Contact[]>([]);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "ok" | "error"; text: string } | null>(null);
  const [sendOpen, setSendOpen] = useState(false);
  const locked = record?.status === "signed";

  useEffect(() => {
    listDashboardProperties({ perPage: 100 }).then((r) => setProperties(r.properties)).catch(() => {});
    listContacts({ perPage: 100, sort: "name" }).then((r) => setContacts(r.contacts)).catch(() => {});
  }, []);

  const set = (key: string, value: string) => setValues((v) => ({ ...v, [key]: value }));
  const fillParty = (slot: string, contact: Contact | undefined) => {
    if (!contact) return;
    setValues((v) => ({ ...v, [`${slot}_nom`]: contact.name, [`${slot}_tel`]: contact.phone ?? contact.whatsapp ?? "", [`${slot}_adresse`]: contact.address ?? v[`${slot}_adresse`] ?? "" }));
  };
  const fillProperty = (id: number) => {
    setPropertyId(id || null);
    const p = properties.find((x) => x.id === id);
    if (!p) return;
    const address = [p.address, p.district_name, p.city_name].filter(Boolean).join(", ");
    const price = Math.round(p.price).toLocaleString("fr-FR").replace(/ /g, " ");
    setValues((v) => {
      const next: ContractValues = { ...v, bien_type: PROPERTY_TYPES[p.type] ?? p.type, bien_adresse: address, bien_surface: String(p.surface || ""), bien_pieces: String((p.bedrooms || 0) + 1) };
      if (template.fields.includes("prix") && p.transaction_type !== "rent") next.prix = price;
      if (template.fields.includes("loyer") && p.transaction_type === "rent") next.loyer = price;
      return next;
    });
    if (template.owner && p.owner_contact_id) {
      const owner = contacts.find((c) => c.id === p.owner_contact_id);
      if (owner) fillParty(template.owner, owner);
    }
  };

  const fee = template.id === "honoraires" ? computedFee(values) : 0;
  const shownValues = useMemo(() => (template.id === "honoraires" && !values.montant && fee ? { ...values, montant: Math.round(fee).toLocaleString("fr-FR").replace(/ /g, " ") } : values), [template.id, values, fee]);

  async function save(): Promise<ContractRecord> {
    const body = { language, data: Object.fromEntries(Object.entries(shownValues).filter(([, v]) => v !== "")), property_id: propertyId, commercial_id: commercialId };
    const saved = record ? await updateContract(record.id, body) : await createContract({ template: template.id, ...body });
    setRecord(saved);
    return saved;
  }
  async function run(action: () => Promise<string | void>) {
    setBusy(true); setMessage(null);
    try {
      const text = await action();
      if (text) setMessage({ tone: "ok", text });
      onChanged();
    } catch (error) {
      setMessage({ tone: "error", text: errorText(error) });
    } finally {
      setBusy(false);
    }
  }

  const sections: { title: string; keys: string[] }[] = [
    ...template.parties.map((p) => ({ title: p.fr, keys: (template.shortParties ? PARTY_SHORT : PARTY_FULL).map((k) => `${p.slot}_${k}`) })),
    ...(template.bien ? [{ title: "Le bien", keys: ["bien_type", "bien_surface", "bien_adresse", "bien_pieces", "bien_tf"] }] : []),
    { title: "Conditions", keys: template.fields },
    { title: "Signature", keys: ["lieu", "date_acte", "agent"] },
  ];
  const signatures = Object.fromEntries((record?.signers ?? []).map((s) => [s.slot, { image: s.signature, signedAt: s.signed_at }]));

  return (
    <div className="flex flex-wrap items-start gap-6">
      <div className="no-print flex min-w-0 max-w-[470px] flex-[1_1_360px] flex-col gap-3.5">
        <button type="button" onClick={onBack} className="self-start py-1.5 text-sm font-semibold text-[#17784A]">← Tous les modèles</button>
        <div>
          <div className="text-xs uppercase tracking-[0.08em] text-[#5B665F]">{CATEGORY_LABELS[template.cat]}{record ? ` · ${record.reference}` : ""}</div>
          <h2 className="mt-1 text-[22px] font-bold">{template.name}</h2>
          {record && <span className={`mt-2 inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold ${STATUS_STYLE[record.status]}`}>{STATUS_LABELS[record.status]}</span>}
        </div>
        {template.note && <div className="rounded-xl border border-[#BFD2EA] bg-[#E6EEF8] px-3.5 py-2.5 text-[13px] leading-relaxed text-[#1B3A5E]">{template.note}</div>}
        {template.id === "honoraires" && (
          <div className="rounded-xl border border-[#A8D8B9] bg-[#DDF1E4] px-3.5 py-2.5 text-[13px] leading-relaxed text-[#124D2E]">
            <strong>Honoraires : {fee ? formatMad(fee) : "prix × %"}</strong> · ajoutés automatiquement dans Finance (revenus) au nom du commercial dès que le document est signé.
          </div>
        )}
        {locked && <div className="rounded-xl border border-[#A8D8B9] bg-[#DDF1E4] px-3.5 py-2.5 text-[13px] text-[#124D2E]">Contrat signé : il ne peut plus être modifié. Vous pouvez le réimprimer.</div>}

        <fieldset disabled={locked} className="flex flex-col gap-3.5">
          <div className={`${card} flex flex-col gap-2.5 p-4`}>
            <div className="text-sm font-semibold">Remplir automatiquement</div>
            {template.bien && (
              <label className="flex flex-col gap-1 text-[12.5px] text-[#4F5A53]">
                Bien (liste des biens)
                <select className={input} value={propertyId ?? ""} onChange={(e) => fillProperty(Number(e.target.value))}>
                  <option value="">— Choisir —</option>
                  {properties.map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}
                </select>
              </label>
            )}
            {template.parties.map((p) => (
              <label key={p.slot} className="flex flex-col gap-1 text-[12.5px] text-[#4F5A53]">
                {p.fr} (contacts)
                <select className={input} defaultValue="" onChange={(e) => fillParty(p.slot, contacts.find((c) => c.id === Number(e.target.value)))}>
                  <option value="">— Choisir —</option>
                  {contacts.map((c) => <option key={c.id} value={c.id}>{c.name}{c.phone ? ` · ${c.phone}` : ""}</option>)}
                </select>
              </label>
            ))}
            {options && options.commercials.length > 1 && (
              <label className="flex flex-col gap-1 text-[12.5px] text-[#4F5A53]">
                Commercial responsable
                <select className={input} value={commercialId ?? ""} onChange={(e) => setCommercialId(Number(e.target.value) || null)}>
                  <option value="">Moi</option>
                  {options.commercials.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
              </label>
            )}
          </div>
          {sections.map((section) => (
            <div key={section.title} className={`${card} flex flex-col gap-2.5 p-4`}>
              <div className="text-sm font-semibold">{section.title}</div>
              <div className="grid grid-cols-2 gap-2.5">
                {section.keys.map((key) => {
                  const base = key.replace(/^p[12]_/, "");
                  const options = SELECT_FIELDS[base];
                  return (
                    <label key={key} className={`flex min-w-0 flex-col gap-1 text-[12.5px] text-[#4F5A53] ${WIDE_FIELDS.has(base) ? "col-span-2" : ""}`}>
                      {LABELS[base] ?? base}
                      {options ? (
                        <select className={input} value={values[key] ?? ""} onChange={(e) => set(key, e.target.value)}>
                          <option value="">—</option>
                          {options.map((o) => <option key={o} value={o}>{o}</option>)}
                        </select>
                      ) : (
                        <input
                          className={input}
                          type={DATE_FIELDS.has(base) ? "date" : base === "heure_visite" ? "time" : NUMBER_FIELDS.has(base) ? "number" : "text"}
                          inputMode={/loyer|prix|caution|charges|avance|montant|commission/.test(base) ? "decimal" : undefined}
                          value={(base === "montant" ? shownValues[key] : values[key]) ?? ""}
                          onChange={(e) => set(key, e.target.value)}
                        />
                      )}
                    </label>
                  );
                })}
              </div>
            </div>
          ))}
        </fieldset>
      </div>

      <div className="flex min-w-0 flex-[999_1_640px] flex-col gap-3.5">
        <div className="no-print flex flex-wrap items-center justify-between gap-3">
          <div className="flex gap-1 rounded-full bg-[#E3E8E3] p-1">
            {([["fr", "Français"], ["ar", "العربية"], ["bi", "Bilingue"]] as const).map(([value, label]) => (
              <button key={value} type="button" className={pill(language === value)} onClick={() => setLanguage(value)} disabled={locked}>{label}</button>
            ))}
          </div>
          <div className="flex flex-wrap gap-2">
            {!locked && (
              <button type="button" disabled={busy} onClick={() => run(async () => `Brouillon enregistré · ${(await save()).reference}`)} className="h-11 rounded-full border border-[#9AA79F] bg-white px-4 font-semibold disabled:opacity-60">
                Enregistrer
              </button>
            )}
            {!locked && (
              <button type="button" disabled={busy} onClick={() => run(async () => { await save(); setSendOpen(true); })} className="h-11 rounded-full px-[18px] font-bold disabled:opacity-60" style={{ background: C.sky, color: "#082F49" }}>
                Envoyer pour signature
              </button>
            )}
            <button
              type="button"
              disabled={busy}
              onClick={() => run(async () => {
                const saved = locked && record ? record : await save();
                setRecord(await markPrinted(saved.id));
                setTimeout(() => window.print(), 150);
              })}
              className="h-11 rounded-full bg-[#0F1714] px-[18px] font-bold text-white disabled:opacity-60"
            >
              Imprimer A4
            </button>
          </div>
        </div>
        {message && <div className={`no-print rounded-xl px-3.5 py-2.5 text-[13.5px] ${message.tone === "ok" ? "bg-[#0F1714] text-[#DDF1E4]" : "bg-[#FBE3E0] text-[#8E2219]"}`}>{message.text}</div>}
        {sendOpen && record && <SendPanel record={record} template={template} values={shownValues} onClose={() => setSendOpen(false)} onSent={(r) => { setRecord(r); onChanged(); }} />}
        {record && <SignerStrip record={record} onUpdated={setRecord} />}
        <div className="contract-print overflow-x-auto pb-2">
          <ContractSheet templateId={template.id} values={shownValues} language={language} settings={settings} reference={record?.reference ?? null} verificationCode={record?.verification_code ?? null} signatures={signatures} />
        </div>
      </div>
    </div>
  );
}

function SendPanel({ record, template, values, onClose, onSent }: { record: ContractRecord; template: ContractTemplate; values: ContractValues; onClose: () => void; onSent: (r: ContractRecord) => void }) {
  const unsigned = template.parties.filter((p) => !record.signers.find((s) => s.slot === p.slot && s.signed_at));
  const [slot, setSlot] = useState<string>(unsigned[unsigned.length - 1]?.slot ?? "p1");
  const [channel, setChannel] = useState<SignChannel>("whatsapp");
  const [phone, setPhone] = useState(values[`${slot}_tel`] ?? "");
  const [result, setResult] = useState<{ url: string; text: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const first = (values[`${slot}_nom`] ?? "").split(" ")[0] || "";
  const message = (url: string) => `السلام عليكم ${first}،\nهذا هو ${template.ar} ديالك مع خدماتنا. افتح الرابط، اقرأ العقد ووقع من التيليفون ديالك:\n${url}\n\nBonjour ${first}, voici votre ${template.name.toLowerCase()} (${record.reference}) à signer en ligne.`;

  async function send() {
    setBusy(true); setError("");
    try {
      const response = await sendForSignature(record.id, { slot, channel, phone: phone || undefined });
      const text = message(response.url);
      setResult({ url: response.url, text });
      onSent(response.contract);
      if (channel === "whatsapp" && phone) window.open(`https://wa.me/${waNumber(phone)}?text=${encodeURIComponent(text)}`, "_blank");
      else if (channel === "sms" && phone) window.location.href = `sms:${phone}?&body=${encodeURIComponent(text)}`;
      else {
        await navigator.clipboard?.writeText(text).catch(() => {});
        if (channel === "instagram") window.open("https://www.instagram.com/direct/inbox/", "_blank");
      }
    } catch (err) {
      setError(errorText(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="no-print flex flex-col gap-3 rounded-2xl border-2 bg-white p-[18px]" style={{ borderColor: C.sky }}>
      <div className="flex items-center justify-between gap-3">
        <div className="text-base font-bold" style={{ color: C.skyText }}>Envoyer le lien de signature</div>
        <button type="button" onClick={onClose} aria-label="Fermer" className="h-10 w-10 rounded-full text-xl text-[#4F5A53] hover:bg-[#F2F4F1]">×</button>
      </div>
      {unsigned.length === 0 ? (
        <p className="text-sm text-[#4F5A53]">Toutes les parties ont déjà signé.</p>
      ) : (
        <>
          <div className="flex flex-wrap gap-2">
            {unsigned.map((p) => (
              <button key={p.slot} type="button" onClick={() => { setSlot(p.slot); setPhone(values[`${p.slot}_tel`] ?? ""); }} className={chip(slot === p.slot)}>{p.fr}{values[`${p.slot}_nom`] ? ` · ${values[`${p.slot}_nom`]}` : ""}</button>
            ))}
          </div>
          <div className="flex flex-wrap gap-2">
            {CHANNELS.map((c) => (
              <button key={c.value} type="button" onClick={() => setChannel(c.value)} className={`h-10 rounded-full border px-4 text-[13.5px] ${channel === c.value ? "font-semibold" : "border-[#CBD3CC] bg-white"}`} style={channel === c.value ? { background: C.skySoft, borderColor: C.sky, color: C.skyText } : undefined}>{c.label}</button>
            ))}
          </div>
          {(channel === "whatsapp" || channel === "sms") && (
            <label className="flex max-w-xs flex-col gap-1 text-[12.5px] text-[#4F5A53]">Téléphone du signataire<input className={input} value={phone} onChange={(e) => setPhone(e.target.value)} placeholder="06 00 00 00 00" /></label>
          )}
          <p className="text-[12.5px] leading-relaxed text-[#4F5A53]">
            {channel === "instagram" ? "Le message est copié : collez-le dans la conversation Instagram du client. " : channel === "link" ? "Le message avec le lien est copié. " : ""}
            Le client ouvre le lien, lit le contrat, prend en photo sa CIN et signe avec le doigt. Le contrat signé revient ici et dans le dossier du bien. Le lien est valable 7 jours.
          </p>
          <button type="button" disabled={busy} onClick={send} className="h-11 self-start rounded-full px-6 font-bold disabled:opacity-60" style={{ background: C.sky, color: "#082F49" }}>
            {busy ? "Envoi…" : "Envoyer"}
          </button>
          {result && (
            <div className="rounded-xl px-3.5 py-3 text-[13px]" style={{ background: C.skySoft, color: C.skyText }}>
              Lien prêt : <span className="break-all font-semibold">{result.url}</span>{" "}
              <button type="button" className="ml-1 underline" onClick={() => navigator.clipboard?.writeText(result.text)}>Copier le message</button>
            </div>
          )}
          {error && <p className="text-sm text-[#8E2219]">{error}</p>}
        </>
      )}
    </div>
  );
}

function SignerStrip({ record, onUpdated }: { record: ContractRecord; onUpdated: (r: ContractRecord) => void }) {
  const [busy, setBusy] = useState(false);
  return (
    <div className="no-print flex flex-wrap items-center gap-2 text-[13px]">
      {record.signers.map((s) => (
        <span key={s.id} className="flex items-center gap-2 rounded-full px-3 py-1.5" style={s.signed_at ? { background: "#DDF1E4", color: "#145A36" } : { background: C.skySoft, color: C.skyText }}>
          <strong>{s.name ?? s.slot}</strong>
          {s.signed_at ? `signé ${fmtDateTime(s.signed_at)}` : `envoyé ${fmtDateTime(s.sent_at)} · ${s.open_count ? `ouvert ${s.open_count}×` : "pas ouvert"}`}
          {s.signed_at && <button type="button" className="underline" onClick={() => openProtectedFile(signerFileUrl(record.id, s.id, "identity-front"))}>CIN</button>}
          {s.has_identity_back && <button type="button" className="underline" onClick={() => openProtectedFile(signerFileUrl(record.id, s.id, "identity-back"))}>verso</button>}
        </span>
      ))}
      {record.has_scan && <button type="button" className="rounded-full border border-[#CBD3CC] bg-white px-3 py-1.5" onClick={() => openProtectedFile(scanUrl(record.id))}>Voir le scan signé</button>}
      {record.status !== "signed" && (
        <label className="cursor-pointer rounded-full border border-[#CBD3CC] bg-white px-3 py-1.5">
          {busy ? "Envoi…" : "Joindre le scan signé (papier)"}
          <input type="file" accept="image/*,application/pdf" className="sr-only" disabled={busy} onChange={async (e) => {
            const file = e.target.files?.[0];
            if (!file) return;
            setBusy(true);
            try { onUpdated(await uploadScan(record.id, file)); } finally { setBusy(false); }
          }} />
        </label>
      )}
    </div>
  );
}

/* ------------------------------------------------------------ Lists & tabs */

function useContractList(params: { status?: string; search?: string; signing?: boolean }) {
  const key = JSON.stringify(params);
  const [paging, setPaging] = useState({ key, page: 1 });
  const page = paging.key === key ? paging.page : 1;
  const [nonce, setNonce] = useState(0);
  const [result, setResult] = useState<{ tag: string; rows: ContractRecord[]; lastPage: number }>({ tag: "", rows: [], lastPage: 1 });
  const tag = `${key}|${page}|${nonce}`;
  useEffect(() => {
    let alive = true;
    listContracts({ ...JSON.parse(key), page })
      .then((r) => alive && setResult({ tag, rows: r.contracts, lastPage: r.pagination.last_page }))
      .catch(() => alive && setResult({ tag, rows: [], lastPage: 1 }));
    return () => {
      alive = false;
    };
  }, [key, page, tag]);
  return {
    rows: result.rows,
    page,
    setPage: (p: number) => setPaging({ key, page: p }),
    lastPage: result.lastPage,
    loading: result.tag !== tag,
    reload: () => setNonce((n) => n + 1),
  };
}

function Pager({ page, lastPage, setPage }: { page: number; lastPage: number; setPage: (p: number) => void }) {
  if (lastPage <= 1) return null;
  return (
    <div className="flex items-center gap-2 text-sm">
      <button type="button" className={chip(false)} disabled={page <= 1} onClick={() => setPage(page - 1)}>Précédent</button>
      <span>{page} / {lastPage}</span>
      <button type="button" className={chip(false)} disabled={page >= lastPage} onClick={() => setPage(page + 1)}>Suivant</button>
    </div>
  );
}

const th = "border-b border-[#E6EAE5] bg-[#F6F8F6] px-3.5 py-3 text-left font-semibold text-[#4F5A53]";
const td = "border-b border-[#E6EAE5] px-3.5 py-3 align-top";

function History({ onOpen }: { onOpen: (id: number) => void }) {
  const [status, setStatus] = useState("");
  const [search, setSearch] = useState("");
  const list = useContractList({ status: status || undefined, search: search || undefined });
  return (
    <div className="no-print flex flex-col gap-3.5">
      <div className="flex flex-wrap items-center gap-2">
        <input className="h-10 min-w-0 flex-[1_1_240px] rounded-xl border border-[#CBD3CC] bg-white px-3.5 text-sm" placeholder="Rechercher : n°, nom du client…" value={search} onChange={(e) => setSearch(e.target.value)} aria-label="Rechercher un contrat" />
        {(["", "draft", "printed", "pending", "signed", "expired"] as const).map((s) => (
          <button key={s} type="button" className={chip(status === s)} onClick={() => setStatus(s)}>{s ? STATUS_LABELS[s] : "Tous"}</button>
        ))}
      </div>
      <div className="overflow-x-auto">
        <table className={`${card} w-full min-w-[900px] border-separate border-spacing-0 overflow-hidden text-[13.5px]`}>
          <thead><tr><th className={th}>N°</th><th className={th}>Modèle</th><th className={th}>Client</th><th className={th}>Bien</th><th className={th}>Commercial</th><th className={th}>Date</th><th className={th}>Statut</th><th className={th}>Actions</th></tr></thead>
          <tbody>
            {list.rows.map((c) => (
              <tr key={c.id}>
                <td className={`${td} whitespace-nowrap font-semibold`}>{c.reference}</td>
                <td className={td}>{c.template_name}</td>
                <td className={td}>{c.client_name ?? "—"}</td>
                <td className={td}>{c.property_title ?? "—"}</td>
                <td className={td}>{c.commercial?.name ?? "—"}</td>
                <td className={`${td} whitespace-nowrap`}>{fmtDate(c.created_at)}</td>
                <td className={td}><span className={`whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ${STATUS_STYLE[c.status]}`}>{STATUS_LABELS[c.status]}{c.status === "signed" && c.signed_via ? (c.signed_via === "online" ? " en ligne" : " · papier") : ""}</span></td>
                <td className={`${td} whitespace-nowrap`}>
                  <button type="button" className="rounded-lg border border-[#CBD3CC] px-2.5 py-1.5 text-[12.5px]" onClick={() => onOpen(c.id)}>Ouvrir</button>{" "}
                  {c.status !== "signed" && (
                    <button type="button" className="rounded-lg border border-[#E8A49C] px-2.5 py-1.5 text-[12.5px] text-[#8E2219]" onClick={async () => { if (window.confirm(`Supprimer ${c.reference} ?`)) { await deleteContract(c.id); list.reload(); } }}>Supprimer</button>
                  )}
                </td>
              </tr>
            ))}
            {!list.loading && list.rows.length === 0 && <tr><td className={td} colSpan={8}>Aucun contrat pour le moment.</td></tr>}
          </tbody>
        </table>
      </div>
      <Pager page={list.page} lastPage={list.lastPage} setPage={list.setPage} />
    </div>
  );
}

function Signatures({ onOpen }: { onOpen: (id: number) => void }) {
  const list = useContractList({ signing: true });
  const steps = [
    ["1 · Envoi", "Le commercial envoie le lien sur WhatsApp, Instagram ou SMS."],
    ["2 · Lecture", "Le client ouvre le lien et lit le contrat en français ou en arabe."],
    ["3 · Identité + signature", "Photo de la CIN, puis signature avec le doigt."],
    ["4 · Retour", "Le contrat signé revient ici, avec la date et l’heure."],
  ];
  return (
    <div className="no-print flex flex-col gap-4">
      <div className="grid grid-cols-[repeat(auto-fit,minmax(220px,1fr))] gap-3">
        {steps.map(([title, text], i) => (
          <div key={title} className="rounded-2xl p-4" style={i === 3 ? { background: C.sky, color: "#082F49" } : { background: C.dark, color: "#fff" }}>
            <div className="text-[13px] font-bold" style={{ color: i === 3 ? "#082F49" : "#7DD3FC" }}>{title}</div>
            <div className="mt-1.5 text-sm leading-relaxed">{text}</div>
          </div>
        ))}
      </div>
      <div className="overflow-x-auto">
        <table className={`${card} w-full min-w-[860px] border-separate border-spacing-0 overflow-hidden text-[13.5px]`}>
          <thead><tr><th className={th}>N°</th><th className={th}>Contrat</th><th className={th}>Signataire</th><th className={th}>Canal</th><th className={th}>Suivi</th><th className={th}>Statut</th><th className={th}>Action</th></tr></thead>
          <tbody>
            {list.rows.flatMap((c) => c.signers.map((s) => {
              const expired = !s.signed_at && s.expires_at && new Date(s.expires_at) < new Date();
              return (
                <tr key={s.id}>
                  <td className={`${td} whitespace-nowrap font-semibold`}>{c.reference}</td>
                  <td className={td}>{c.template_name}</td>
                  <td className={td}>{s.name ?? "—"}</td>
                  <td className={td}><span className="rounded-full px-2.5 py-0.5 text-xs font-semibold" style={{ background: C.skySoft, color: C.skyText }}>{CHANNELS.find((x) => x.value === s.channel)?.label ?? "Lien"}</span></td>
                  <td className={`${td} text-[#4F5A53]`}>{s.signed_at ? `Signé ${fmtDateTime(s.signed_at)}` : `Envoyé ${fmtDateTime(s.sent_at)} · ${s.open_count ? `ouvert ${s.open_count}×` : "pas ouvert"}`}</td>
                  <td className={td}><span className={`whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ${s.signed_at ? STATUS_STYLE.signed : expired ? STATUS_STYLE.expired : STATUS_STYLE.pending}`}>{s.signed_at ? "Signé" : expired ? "Lien expiré" : "En attente"}</span></td>
                  <td className={td}><button type="button" onClick={() => onOpen(c.id)} className="whitespace-nowrap rounded-lg px-3 py-1.5 text-[12.5px] font-semibold" style={s.signed_at ? { border: "1px solid #CBD3CC" } : { background: C.sky, color: "#082F49" }}>{s.signed_at ? "Voir" : expired ? "Renvoyer" : "Relancer"}</button></td>
                </tr>
              );
            }))}
            {!list.loading && list.rows.length === 0 && <tr><td className={td} colSpan={7}>Aucun contrat envoyé pour signature.</td></tr>}
          </tbody>
        </table>
      </div>
      <Pager page={list.page} lastPage={list.lastPage} setPage={list.setPage} />
    </div>
  );
}

const LEVEL_STYLE: Record<ContractAlert["level"], { box: string; tag: string; btn: string }> = {
  red: { box: "border-[#E8A49C] bg-[#FBE3E0]", tag: "text-[#8E2219]", btn: "bg-[#C0362C]" },
  orange: { box: "border-[#EEC48C] bg-[#FDEBD3]", tag: "text-[#7A4507]", btn: "bg-[#0F1714]" },
  blue: { box: "border-[#BFD2EA] bg-[#E6EEF8]", tag: "text-[#1B3A5E]", btn: "bg-[#0F1714]" },
};

function Alerts({ alerts, onOpen, onRefresh }: { alerts: ContractAlert[]; onOpen: (id: number) => void; onRefresh: () => void }) {
  useEffect(() => { onRefresh(); }, [onRefresh]);
  return (
    <div className="no-print flex flex-wrap items-start gap-5">
      <div className="flex min-w-0 flex-[999_1_520px] flex-col gap-2.5">
        {alerts.length === 0 && <div className={`${card} p-5 text-[#4F5A53]`}>Rien à signaler aujourd’hui.</div>}
        {alerts.map((a) => (
          <div key={`${a.contract_id}-${a.key}`} className={`flex flex-wrap items-center justify-between gap-3 rounded-2xl border px-4 py-3.5 ${LEVEL_STYLE[a.level].box}`}>
            <div className="flex min-w-0 flex-col gap-0.5">
              <span className={`text-xs font-bold uppercase tracking-[0.05em] ${LEVEL_STYLE[a.level].tag}`}>{a.kind} · {a.reference}</span>
              <span className="text-[15px] font-semibold">{a.title}</span>
              <span className="text-[13px] text-[#3A453F]">{a.detail}</span>
            </div>
            <button type="button" onClick={() => onOpen(a.contract_id)} className={`h-10 rounded-full px-4 text-[13px] font-semibold text-white ${LEVEL_STYLE[a.level].btn}`}>Ouvrir le contrat</button>
          </div>
        ))}
      </div>
      <div className={`${card} flex flex-[1_1_300px] flex-col gap-2.5 p-[18px] text-[13.5px]`}>
        <div className="text-[15px] font-bold">Quand prévenir ?</div>
        {[["Fin de bail", "60 j avant (rouge à 30 j)"], ["Loyer sans quittance", "3 j après l’échéance"], ["Révision du loyer", "30 j avant (tous les 3 ans)"], ["Mandat qui expire", "15 j avant"], ["Signature pas faite", "après 48 h"]].map(([a, b]) => (
          <div key={a} className="flex justify-between gap-2 border-b border-[#EEF1EE] pb-2"><span>{a}</span><strong>{b}</strong></div>
        ))}
        <p className="leading-relaxed text-[#4F5A53]">Chaque matin à 9 h, le commercial du contrat et l’admin reçoivent les nouvelles alertes dans la cloche. Le loyer est considéré payé quand une quittance du mois est faite.</p>
      </div>
    </div>
  );
}

function Dossiers({ onOpen }: { onOpen: (id: number) => void }) {
  const [list, setList] = useState<DossierSummary[]>([]);
  const [selected, setSelected] = useState<number | null>(null);
  const [detail, setDetail] = useState<DossierDetail | null>(null);
  const [label, setLabel] = useState("");
  const [category, setCategory] = useState("owner");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  useEffect(() => {
    listDossiers().then((rows) => { setList(rows); setSelected((s) => s ?? rows[0]?.property_id ?? null); }).catch(() => {});
  }, []);
  const load = useCallback(() => { if (selected) getDossier(selected).then(setDetail).catch(() => setDetail(null)); }, [selected]);
  useEffect(() => { load(); }, [load]);

  return (
    <div className="no-print flex flex-wrap items-start gap-5">
      <div className="flex max-w-[320px] flex-[1_1_260px] flex-col gap-2">
        {list.length === 0 && <div className={`${card} p-4 text-sm text-[#4F5A53]`}>Les dossiers apparaissent dès qu’un contrat est lié à un bien.</div>}
        {list.map((d) => (
          <button key={d.property_id} type="button" onClick={() => setSelected(d.property_id)} className={`flex flex-col items-start gap-1 rounded-xl bg-white p-3.5 text-left ${selected === d.property_id ? "border-2 border-[#17784A]" : "border border-[#DCE2DC]"}`}>
            <span className="font-semibold">{d.title}</span>
            <span className="text-[12.5px] text-[#4F5A53]">{d.contracts} contrat(s) · {d.documents} document(s)</span>
          </button>
        ))}
      </div>
      {detail && (
        <div className={`${card} flex min-w-0 flex-[999_1_520px] flex-col gap-4 p-5`}>
          <div>
            <div className="text-xl font-bold">{detail.title}</div>
            <div className="text-[13.5px] text-[#4F5A53]">{detail.kind === "vente" ? "Vente" : "Location"}{detail.parties.map((p) => ` · ${p.label} : ${p.name}`).join("")}</div>
          </div>
          <div className="grid grid-cols-[repeat(auto-fit,minmax(230px,1fr))] gap-4">
            <div className="flex flex-col gap-2">
              <div className="text-[13px] font-bold uppercase tracking-[0.06em] text-[#48524C]">Documents attendus</div>
              {detail.expected.map((e) => (
                <div key={e.label} className="flex items-center justify-between gap-2 rounded-xl border border-[#E6EAE5] px-3 py-2 text-[13.5px]">
                  <span>{e.label}</span>
                  {e.received ? <span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${STATUS_STYLE.signed}`}>Reçu</span> : (
                    <button type="button" onClick={() => { setLabel(e.label); setCategory(e.category); }} className="rounded-full bg-[#FBE3E0] px-2.5 py-0.5 text-xs font-semibold text-[#8E2219]">Manquant · ajouter</button>
                  )}
                </div>
              ))}
            </div>
            <div className="flex flex-col gap-2">
              <div className="text-[13px] font-bold uppercase tracking-[0.06em] text-[#48524C]">Documents reçus</div>
              {detail.documents.length === 0 && <p className="text-sm text-[#4F5A53]">Aucun document.</p>}
              {detail.documents.map((d) => (
                <div key={d.id} className="flex items-center justify-between gap-2 rounded-xl border border-[#E6EAE5] px-3 py-2 text-[13.5px]">
                  <button type="button" className="text-left underline-offset-2 hover:underline" onClick={() => openProtectedFile(documentUrl(d.id))}>{d.label}</button>
                  <button type="button" aria-label={`Supprimer ${d.label}`} className="text-[#8E2219]" onClick={async () => { if (window.confirm("Supprimer ce document ?")) { await deleteDossierDocument(d.id); load(); } }}>×</button>
                </div>
              ))}
            </div>
            <div className="flex flex-col gap-2">
              <div className="text-[13px] font-bold uppercase tracking-[0.06em] text-[#48524C]">Contrats</div>
              {detail.contracts.map((c) => (
                <button key={c.id} type="button" onClick={() => onOpen(c.id)} className="flex items-center justify-between gap-2 rounded-xl border border-[#E6EAE5] px-3 py-2 text-left text-[13.5px]">
                  <span>{c.template_name}<span className="block text-xs text-[#5B665F]">{c.reference}</span></span>
                  <span className={`whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ${STATUS_STYLE[c.status]}`}>{STATUS_LABELS[c.status]}</span>
                </button>
              ))}
            </div>
          </div>
          <form
            className="flex flex-wrap items-end gap-2 border-t border-[#E6EAE5] pt-4"
            onSubmit={async (e) => {
              e.preventDefault();
              const file = (e.currentTarget.elements.namedItem("file") as HTMLInputElement).files?.[0];
              if (!file || !label.trim()) { setError("Choisissez un nom et un fichier."); return; }
              setBusy(true); setError("");
              try { await uploadDossierDocument(detail.property_id, { label: label.trim(), category, file }); setLabel(""); e.currentTarget.reset(); load(); }
              catch (err) { setError(errorText(err)); } finally { setBusy(false); }
            }}
          >
            <label className="flex flex-[1_1_200px] flex-col gap-1 text-[12.5px] text-[#4F5A53]">Nom du document<input className={input} value={label} onChange={(e) => setLabel(e.target.value)} placeholder="CIN du vendeur…" /></label>
            <label className="flex flex-col gap-1 text-[12.5px] text-[#4F5A53]">Pour
              <select className={input} value={category} onChange={(e) => setCategory(e.target.value)}>
                <option value="owner">Propriétaire / vendeur</option><option value="client">Client / acheteur / locataire</option><option value="property">Le bien</option><option value="contract">Contrat signé</option><option value="other">Autre</option>
              </select>
            </label>
            <label className="flex flex-col gap-1 text-[12.5px] text-[#4F5A53]">Fichier<input name="file" type="file" accept="image/*,application/pdf" className="text-sm" /></label>
            <button type="submit" disabled={busy} className="h-10 rounded-full bg-[#17784A] px-5 font-semibold text-white disabled:opacity-60">{busy ? "Envoi…" : "+ Ajouter"}</button>
            {error && <span className="w-full text-sm text-[#8E2219]">{error}</span>}
          </form>
        </div>
      )}
    </div>
  );
}

function Stats() {
  const [month, setMonth] = useState(() => today().slice(0, 7));
  const [stats, setStats] = useState<ContractStats | null>(null);
  useEffect(() => { getStats(month).then(setStats).catch(() => {}); }, [month]);
  if (!stats) return <div className="no-print text-[#4F5A53]">Chargement…</div>;
  const growth = stats.previous_total ? Math.round(((stats.total - stats.previous_total) / stats.previous_total) * 100) : null;
  const maxC = Math.max(1, ...stats.by_commercial.map((b) => b.count));
  const maxT = Math.max(1, ...stats.by_template.map((b) => b.count));
  const kpis = [
    { label: "Contrats ce mois", value: String(stats.total), sub: growth === null ? "—" : `${growth >= 0 ? "+" : ""}${growth} % vs mois précédent`, style: { background: C.dark, color: "#fff" } },
    { label: "Signés", value: String(stats.signed), sub: `${stats.signed_online} en ligne · ${stats.signed - stats.signed_online} sur papier`, style: { background: C.green, color: "#fff" } },
    { label: "En attente de signature", value: String(stats.pending), sub: `${stats.expired} lien(s) expiré(s)`, style: { background: C.sky, color: "#082F49" } },
    { label: "Honoraires signés", value: formatMad(stats.fees_cents / 100), sub: "envoyés dans Finance", style: { background: "#fff", color: "#101412", border: `1px solid ${C.line}` } },
  ];
  return (
    <div className="no-print flex flex-col gap-4">
      <label className="flex items-center gap-2 self-start text-sm">Mois<input type="month" value={month} onChange={(e) => setMonth(e.target.value)} className="h-10 rounded-lg border border-[#CBD3CC] bg-white px-2.5" /></label>
      <div className="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-3">
        {kpis.map((k) => (
          <div key={k.label} className="flex flex-col gap-1 rounded-2xl px-[18px] py-4" style={k.style}>
            <span className="text-[13px] opacity-85">{k.label}</span><span className="text-[28px] font-bold">{k.value}</span><span className="text-[12.5px] opacity-85">{k.sub}</span>
          </div>
        ))}
      </div>
      <div className="grid grid-cols-[repeat(auto-fit,minmax(320px,1fr))] gap-4">
        <div className={`${card} flex flex-col gap-3 p-[18px]`}>
          <div className="font-bold">Par commercial</div>
          {stats.by_commercial.length === 0 && <p className="text-sm text-[#4F5A53]">Aucun contrat ce mois.</p>}
          {stats.by_commercial.map((b) => (
            <div key={b.name} className="grid grid-cols-[90px_minmax(0,1fr)_120px] items-center gap-2.5 text-[13.5px]">
              <span className="truncate">{b.name}</span>
              <span className="flex h-3.5 rounded-md bg-[#EEF1EE]"><span className="block h-3.5 rounded-md bg-[#17784A]" style={{ width: `${(b.count / maxC) * 100}%` }} /></span>
              <span className="text-right text-[#3A453F]">{b.count}{b.fees_cents ? ` · ${formatMad(b.fees_cents / 100)}` : ""}</span>
            </div>
          ))}
        </div>
        <div className={`${card} flex flex-col gap-3 p-[18px]`}>
          <div className="font-bold">Par type de contrat</div>
          {stats.by_template.map((b) => (
            <div key={b.template} className="grid grid-cols-[150px_minmax(0,1fr)_30px] items-center gap-2.5 text-[13.5px]">
              <span className="truncate">{b.name}</span>
              <span className="flex h-3.5 rounded-md bg-[#EEF1EE]"><span className="block h-3.5 rounded-md bg-[#0F1714]" style={{ width: `${(b.count / maxT) * 100}%` }} /></span>
              <span className="text-right text-[#3A453F]">{b.count}</span>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
