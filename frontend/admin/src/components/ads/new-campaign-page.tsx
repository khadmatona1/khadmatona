"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import clsx from "clsx";
import { createCampaign, createLeadForm, getOptions } from "@/lib/ads";
import { modal } from "@/lib/modal";
import { Skeleton } from "@/components/ui/skeleton";
import type { NewCampaignValues } from "@/types/ads";
import {
  ALLOCATION_LABELS, AdsShell, Card, ErrorNote, GhostButton, NotConnected, PlatformLogo, PrimaryButton, SERVICE_LABELS, inputClass, money, useAdsRole, useLoader,
} from "./ads-ui";

const STEPS = ["Campagne", "Ensemble de publicités", "Publicité", "Vérification"];

const OBJECTIVES: [NewCampaignValues["objective"], string, string][] = [
  ["messages", "Messages", "Conversations WhatsApp, Messenger ou Instagram Direct"],
  ["leads", "Prospects", "Formulaire instantané Meta"],
  ["traffic", "Trafic", "Visites sur le site khadmatona.com"],
  ["awareness", "Notoriété", "Couverture maximale de l’annonce"],
];

const DESTINATIONS: Record<NewCampaignValues["objective"], [NewCampaignValues["destination"], string][]> = {
  messages: [["whatsapp", "WhatsApp"], ["messenger", "Messenger"], ["instagram_direct", "Instagram Direct"]],
  leads: [["lead_form", "Formulaire instantané"], ["whatsapp", "WhatsApp (qualifié par l’équipe)"]],
  traffic: [["website", "Site web"]],
  awareness: [["website", "Site web"]],
};

const LOCATIONS: { label: string; lat: string; lng: string }[] = [
  { label: "Marrakech", lat: "31.6295", lng: "-7.9811" },
  { label: "Casablanca", lat: "33.5731", lng: "-7.5898" },
  { label: "Rabat", lat: "34.0209", lng: "-6.8416" },
  { label: "Agadir", lat: "30.4278", lng: "-9.5981" },
  { label: "Tanger", lat: "35.7595", lng: "-5.8340" },
];

/** Meta city keys (Targeting search, type adgeolocation). */
const CITIES: { label: string; key: string }[] = [{ label: "Marrakech", key: "1402781" }];

const POSITIONS: [string, string][] = [
  ["facebook_feed", "Fil Facebook"], ["facebook_reels", "Reels Facebook"], ["facebook_stories", "Stories Facebook"],
  ["instagram_feed", "Fil Instagram"], ["instagram_reels", "Reels Instagram"], ["instagram_stories", "Stories Instagram"], ["messenger_inbox", "Messenger"],
];

const CTAS: [string, string][] = [
  ["WHATSAPP_MESSAGE", "Envoyer un message WhatsApp"], ["MESSAGE_PAGE", "Envoyer un message"], ["LEARN_MORE", "En savoir plus"],
  ["SIGN_UP", "S’inscrire"], ["CONTACT_US", "Nous contacter"], ["BOOK_TRAVEL", "Réserver"],
];

function initialValues(): NewCampaignValues {
  return {
    account_id: "", name: "", objective: "messages", destination: "whatsapp", service: "", allocation: "agency", property_id: "",
    budget_type: "daily", budget: "100", start_time: "", end_time: "", housing: true, country: "MA", page_id: "", instagram_id: "",
    age_min: "18", age_max: "65",
    location: { type: "city", country: "MA", latitude: "31.6295", longitude: "-7.9811", radius_km: "", city_key: "1402781", city_name: "Marrakech" },
    placements: "auto", positions: [],
    creative: {
      source: "upload", source_ad_ids: [], media_type: "image", image_url: "", video_url: "", thumbnail_url: "", object_story_id: "", message: "", title: "", description: "",
      cta: "WHATSAPP_MESSAGE", link: "https://khadmatona.com", lead_form_id: "",
    },
  };
}

function Field({ label, hint, children }: { label: string; hint?: string; children: React.ReactNode }) {
  return (
    <label className="flex flex-col gap-1 text-sm font-semibold">
      {label}
      {children}
      {hint && <span className="text-xs font-normal text-[#5F6672]">{hint}</span>}
    </label>
  );
}

function Choice({ active, onClick, title, text }: { active: boolean; onClick: () => void; title: React.ReactNode; text?: string }) {
  return (
    <button type="button" onClick={onClick} aria-pressed={active}
      className={clsx("flex flex-col items-start gap-1 rounded-xl border p-3 text-left text-sm transition-colors",
        active ? "border-[#FFC629] bg-[#FFF8DB] ring-1 ring-[#FFC629]" : "border-[#E6E8EC] bg-white hover:border-[#C9CDD4]")}>
      <span className="font-semibold">{title}</span>
      {text && <span className="text-xs text-[#5F6672]">{text}</span>}
    </button>
  );
}

export function AdsNewCampaignPage() {
  const router = useRouter();
  const { canManage } = useAdsRole();
  const [v, setV] = useState<NewCampaignValues>(initialValues);
  const [step, setStep] = useState(0);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [formBusy, setFormBusy] = useState(false);
  const opts = useLoader(`options:${v.page_id}`, () => getOptions(v.page_id || undefined));
  const o = opts.data;

  const set = (patch: Partial<NewCampaignValues>) => setV((cur) => ({ ...cur, ...patch }));
  const setLoc = (patch: Partial<NewCampaignValues["location"]>) => setV((cur) => ({ ...cur, location: { ...cur.location, ...patch } }));
  const setCr = (patch: Partial<NewCampaignValues["creative"]>) => setV((cur) => ({ ...cur, creative: { ...cur.creative, ...patch } }));

  if (!canManage) {
    return <AdsShell title="Nouvelle campagne"><Card><p className="text-sm">Seuls l’administrateur et le Media Buyer peuvent créer des campagnes.</p></Card></AdsShell>;
  }
  if (opts.loading && !o) return <AdsShell title="Nouvelle campagne"><Skeleton className="h-96 rounded-2xl" /></AdsShell>;
  if (o && o.accounts.length === 0) return <AdsShell title="Nouvelle campagne"><NotConnected /></AdsShell>;

  const pages = (o?.assets ?? []).filter((a) => a.type === "page");
  const igs = (o?.assets ?? []).filter((a) => a.type === "instagram");
  const pageId = v.page_id || o?.settings?.default_page_id || pages[0]?.external_id || "";
  const igId = v.instagram_id || o?.settings?.default_instagram_id || "";
  const accountId = v.account_id || o?.accounts.find((a) => a.is_selected)?.id || o?.accounts[0]?.id || "";
  const account = o?.accounts.find((a) => a.id === accountId);
  const currency = account?.currency ?? "MAD";
  const budgetCents = Math.round(Number(v.budget || 0) * 100);
  const radius = Number(v.location.radius_km || 0);

  function problems(forStep: number): string[] {
    const list: string[] = [];
    if (forStep >= 0) {
      if (!v.name.trim()) list.push("Nom de la campagne obligatoire.");
      if (!accountId) list.push("Choisissez un compte publicitaire.");
      if (!budgetCents) list.push("Budget obligatoire.");
      if (v.budget_type === "lifetime" && !v.end_time) list.push("Un budget global nécessite une date de fin.");
      if ((v.allocation === "property" || v.allocation === "owner") && !v.property_id) list.push("Choisissez l’appartement concerné.");
    }
    if (forStep >= 1) {
      if (!pageId) list.push("Aucune Page Facebook connectée.");
      if (v.location.type === "radius" && v.housing && radius < 15) list.push("Catégorie Logement : rayon minimum 15 km (règle Meta).");
      if (v.location.type === "city" && !/^\d+$/.test(v.location.city_key)) list.push("Choisissez une ville.");
      if (!v.housing && Number(v.age_min) > Number(v.age_max)) list.push("L’âge minimum doit être inférieur à l’âge maximum.");
      if (v.placements === "manual" && v.positions.length === 0) list.push("Choisissez au moins un emplacement.");
    }
    if (forStep >= 2) {
      const c = v.creative;
      if (c.source === "upload" && c.media_type === "image" && !c.image_url) list.push("Lien de l’image obligatoire.");
      if (c.source === "upload" && c.media_type === "video" && !c.video_url) list.push("Lien de la vidéo obligatoire.");
      if ((c.source === "social_post" || c.source === "page_post") && !c.object_story_id) list.push("Choisissez une publication.");
      if (c.source === "existing_ads" && c.source_ad_ids.length === 0) list.push("Choisissez au moins une publicité existante.");
      if (c.source === "upload" && !c.message.trim()) list.push("Texte principal obligatoire.");
      if (v.destination === "lead_form" && (c.source === "upload" || c.source === "existing_ads") && !c.lead_form_id) list.push("Choisissez un formulaire instantané.");
    }
    return list;
  }

  function next() {
    const p = problems(step);
    if (p.length) { setError(p.join(" ")); return; }
    setError("");
    setStep((s) => Math.min(s + 1, 3));
  }

  async function submit() {
    const p = problems(2);
    if (p.length) { setError(p.join(" ")); return; }
    setBusy(true); setError("");
    try {
      await createCampaign({ ...v, account_id: accountId, page_id: pageId, instagram_id: igId });
      modal.success("Campagne créée sur Meta en PAUSE. Elle ne dépensera rien tant qu’elle n’est pas activée avec confirmation du budget.");
      router.push("/dashboard/ads/campaigns");
    } catch (e) {
      setError(e instanceof Error ? e.message : "Création impossible");
    } finally {
      setBusy(false);
    }
  }

  const selectedPost = o?.social_posts.find((p) => p.platform_post_id === v.creative.object_story_id);
  const reusable = o?.reusable_ads ?? [];
  const pickedAds = v.creative.source_ad_ids.map((id) => reusable.find((a) => a.id === id)).filter((a) => a !== undefined);
  const previewText = v.creative.source === "upload" ? v.creative.message : v.creative.source === "existing_ads" ? pickedAds[0]?.body ?? "" : selectedPost?.caption ?? "";
  const previewImage = v.creative.source === "upload" ? (v.creative.media_type === "image" ? v.creative.image_url : v.creative.thumbnail_url) : v.creative.source === "existing_ads" ? pickedAds[0]?.thumbnail_url ?? "" : "";
  const previewTitle = v.creative.source === "existing_ads" ? pickedAds[0]?.title ?? "" : v.creative.title;
  const zoneLabel = v.location.type === "city"
    ? `${v.location.city_name || v.location.city_key}${v.location.radius_km ? ` + ${v.location.radius_km} km` : " (ville uniquement)"}`
    : v.location.type === "radius"
      ? `${LOCATIONS.find((l) => l.lat === v.location.latitude)?.label ?? `${v.location.latitude}, ${v.location.longitude}`} + ${v.location.radius_km} km`
      : v.location.country;
  const leadFormPicker = v.destination === "lead_form" && (
    <Field label="Formulaire instantané" hint={o?.lead_forms_error ? `Meta : ${o.lead_forms_error}` : (o?.lead_forms ?? []).length === 0 ? "Aucun formulaire trouvé sur cette Page : créez-le dans Meta, puis rechargez." : undefined}>
      <select value={v.creative.lead_form_id} onChange={(e) => setCr({ lead_form_id: e.target.value })} className={inputClass}>
        <option value="">Choisir…</option>
        {o?.lead_forms.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
      </select>
      <button type="button" disabled={formBusy || !pageId} onClick={async () => {
        setFormBusy(true); setError("");
        try {
          const form = await createLeadForm(pageId, `Khadmatona – Prospects ${new Date().toLocaleDateString("fr-FR")}`);
          setCr({ lead_form_id: form.id });
          opts.reload();
          modal.success(form.subscribed ? "Formulaire créé sur la Page. Les leads arriveront dans Leads & agents." : "Formulaire créé. La réception automatique des leads n’a pas pu être activée.");
        } catch (e) {
          setError(e instanceof Error ? e.message : "Création du formulaire impossible");
        } finally {
          setFormBusy(false);
        }
      }} className="self-start text-xs font-semibold text-[#8A6A00] underline disabled:opacity-50">
        {formBusy ? "Création du formulaire…" : "+ Créer le formulaire Khadmatona (nom, téléphone, projet)"}
      </button>
    </Field>
  );

  return (
    <AdsShell title="Nouvelle campagne" subtitle="Créée sur Meta en PAUSE : aucune dépense avant votre activation explicite.">
      <ol className="flex flex-wrap gap-2">
        {STEPS.map((label, i) => (
          <li key={label}>
            <button type="button" onClick={() => i < step && setStep(i)}
              className={clsx("flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm font-semibold",
                i === step ? "border-[#FFC629] bg-[#FFF4CC]" : i < step ? "border-[#E6E8EC] bg-white text-[#1A1D23]" : "border-[#E6E8EC] bg-white text-[#9AA0AA]")}>
              <span className={clsx("grid h-6 w-6 place-items-center rounded-full text-xs", i <= step ? "bg-[#FFC629] text-[#1A1D23]" : "bg-[#EEF0F3] text-[#5F6672]")}>{i + 1}</span>
              {label}
            </button>
          </li>
        ))}
      </ol>

      <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
        <Card>
          <div className="flex flex-col gap-5">
            {step === 0 && (
              <>
                <Field label="Nom de la campagne"><input value={v.name} onChange={(e) => set({ name: e.target.value })} className={inputClass} placeholder="Ex. Location Guéliz · Décembre" /></Field>
                <div className="grid gap-3 sm:grid-cols-2">
                  <Field label="Compte publicitaire">
                    <select value={accountId} onChange={(e) => set({ account_id: Number(e.target.value) })} className={inputClass}>
                      {o?.accounts.map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}
                    </select>
                  </Field>
                  <Field label="Service immobilier">
                    <select value={v.service} onChange={(e) => set({ service: e.target.value as NewCampaignValues["service"] })} className={inputClass}>
                      <option value="">—</option>
                      {Object.entries(SERVICE_LABELS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
                    </select>
                  </Field>
                </div>
                <div>
                  <p className="mb-2 text-sm font-semibold">Objectif</p>
                  <div className="grid gap-2 sm:grid-cols-2">
                    {OBJECTIVES.map(([key, label, text]) => (
                      <Choice key={key} active={v.objective === key} title={label} text={text}
                        onClick={() => set({ objective: key, destination: DESTINATIONS[key][0][0] })} />
                    ))}
                  </div>
                </div>
                <div>
                  <p className="mb-2 text-sm font-semibold">Destination</p>
                  <div className="flex flex-wrap gap-2">
                    {DESTINATIONS[v.objective].map(([key, label]) => (
                      <Choice key={key} active={v.destination === key} onClick={() => set({ destination: key, creative: { ...v.creative, cta: key === "whatsapp" ? "WHATSAPP_MESSAGE" : key === "website" ? "LEARN_MORE" : key === "lead_form" ? "SIGN_UP" : "MESSAGE_PAGE" } })}
                        title={<span className="flex items-center gap-2">{key === "whatsapp" && <PlatformLogo platform="whatsapp" size={16} />}{key === "messenger" && <PlatformLogo platform="messenger" size={16} />}{key === "instagram_direct" && <PlatformLogo platform="instagram" size={16} />}{label}</span>} />
                    ))}
                  </div>
                </div>
                <div className="grid gap-3 sm:grid-cols-3">
                  <Field label="Type de budget">
                    <select value={v.budget_type} onChange={(e) => set({ budget_type: e.target.value as "daily" | "lifetime" })} className={inputClass}>
                      <option value="daily">Journalier</option><option value="lifetime">Global</option>
                    </select>
                  </Field>
                  <Field label={`Montant (${currency === "MAD" ? "DH" : currency})`}><input type="number" min={1} value={v.budget} onChange={(e) => set({ budget: e.target.value })} className={inputClass} /></Field>
                  <div />
                  <Field label="Début (optionnel)"><input type="datetime-local" value={v.start_time} onChange={(e) => set({ start_time: e.target.value })} className={inputClass} /></Field>
                  <Field label={v.budget_type === "lifetime" ? "Fin" : "Fin (optionnel)"}><input type="datetime-local" value={v.end_time} onChange={(e) => set({ end_time: e.target.value })} className={inputClass} /></Field>
                </div>
                <div className="rounded-xl border border-[#E6E8EC] p-3">
                  <label className="flex items-start gap-2 text-sm">
                    <input type="checkbox" checked={v.housing} onChange={(e) => set({ housing: e.target.checked })} className="mt-0.5 h-4 w-4" />
                    <span><b>Catégorie spéciale : Logement (Housing)</b><br /><span className="text-xs text-[#5F6672]">Recommandé pour toute annonce immobilière : Meta impose alors un ciblage sans âge, sexe ni code postal et un rayon d’au moins 15 km.</span></span>
                  </label>
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                  <Field label="Imputation de la dépense (Finance)">
                    <select value={v.allocation} onChange={(e) => set({ allocation: e.target.value as NewCampaignValues["allocation"] })} className={inputClass}>
                      {Object.entries(ALLOCATION_LABELS).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
                    </select>
                  </Field>
                  {(v.allocation === "property" || v.allocation === "owner") && (
                    <Field label="Appartement">
                      <select value={v.property_id} onChange={(e) => set({ property_id: e.target.value ? Number(e.target.value) : "" })} className={inputClass}>
                        <option value="">Choisir…</option>
                        {o?.properties.map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}
                      </select>
                    </Field>
                  )}
                </div>
              </>
            )}

            {step === 1 && (
              <>
                <div className="grid gap-3 sm:grid-cols-2">
                  <Field label="Page Facebook">
                    <select value={pageId} onChange={(e) => set({ page_id: e.target.value })} className={inputClass}>
                      {pages.map((p) => <option key={p.external_id} value={p.external_id}>{p.name}</option>)}
                    </select>
                  </Field>
                  <Field label="Compte Instagram">
                    <select value={igId} onChange={(e) => set({ instagram_id: e.target.value })} className={inputClass}>
                      <option value="">Aucun</option>
                      {igs.map((p) => <option key={p.external_id} value={p.external_id}>{p.name}</option>)}
                    </select>
                  </Field>
                </div>
                <div>
                  <p className="mb-2 text-sm font-semibold">Zone géographique</p>
                  <div className="mb-3 flex flex-wrap gap-2">
                    <Choice active={v.location.type === "city"} onClick={() => setLoc({ type: "city" })} title="Ville" text="La ville seule (comme dans Meta)" />
                    <Choice active={v.location.type === "radius"} onClick={() => setLoc({ type: "radius" })} title="Point + rayon" />
                    <Choice active={v.location.type === "country"} onClick={() => setLoc({ type: "country" })} title="Tout le pays" />
                  </div>
                  {v.location.type === "city" ? (
                    <div className="flex flex-col gap-3">
                      <div className="flex flex-wrap gap-2">
                        {CITIES.map((c) => (
                          <button key={c.key} type="button" onClick={() => setLoc({ city_key: c.key, city_name: c.label })}
                            className={clsx("rounded-full border px-3 py-1 text-sm", v.location.city_key === c.key ? "border-[#FFC629] bg-[#FFF4CC] font-semibold" : "border-[#E6E8EC] bg-white")}>{c.label}</button>
                        ))}
                      </div>
                      <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Clé Meta de la ville"><input value={v.location.city_key} onChange={(e) => setLoc({ city_key: e.target.value.trim(), city_name: "" })} className={inputClass} /></Field>
                        <Field label="Rayon autour (km, optionnel)" hint={v.housing ? "Minimum 15 km (Logement)" : "Vide = la ville seulement"}><input type="number" min={v.housing ? 15 : 10} max={80} value={v.location.radius_km} onChange={(e) => setLoc({ radius_km: e.target.value })} className={inputClass} /></Field>
                      </div>
                    </div>
                  ) : v.location.type === "radius" ? (
                    <div className="flex flex-col gap-3">
                      <div className="flex flex-wrap gap-2">
                        {LOCATIONS.map((l) => (
                          <button key={l.label} type="button" onClick={() => setLoc({ latitude: l.lat, longitude: l.lng })}
                            className={clsx("rounded-full border px-3 py-1 text-sm", v.location.latitude === l.lat ? "border-[#FFC629] bg-[#FFF4CC] font-semibold" : "border-[#E6E8EC] bg-white")}>{l.label}</button>
                        ))}
                      </div>
                      <div className="grid gap-3 sm:grid-cols-3">
                        <Field label="Latitude"><input value={v.location.latitude} onChange={(e) => setLoc({ latitude: e.target.value })} className={inputClass} /></Field>
                        <Field label="Longitude"><input value={v.location.longitude} onChange={(e) => setLoc({ longitude: e.target.value })} className={inputClass} /></Field>
                        <Field label="Rayon (km)" hint={v.housing ? "Minimum 15 km (Logement)" : undefined}><input type="number" min={v.housing ? 15 : 1} max={80} value={v.location.radius_km} onChange={(e) => setLoc({ radius_km: e.target.value })} className={inputClass} /></Field>
                      </div>
                    </div>
                  ) : (
                    <Field label="Pays (code ISO)"><input value={v.location.country} maxLength={2} onChange={(e) => setLoc({ country: e.target.value.toUpperCase() })} className={inputClass} /></Field>
                  )}
                </div>
                {v.housing ? (
                  <p className="rounded-xl bg-[#F4F5F7] p-3 text-xs text-[#5F6672]">Logement : âge 18-65+ et tous les genres, imposés par Meta. Les intérêts détaillés sont limités.</p>
                ) : (
                  <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Âge minimum"><input type="number" min={18} max={65} value={v.age_min} onChange={(e) => set({ age_min: e.target.value })} className={inputClass} /></Field>
                    <Field label="Âge maximum" hint="65 = 65 ans et plus"><input type="number" min={18} max={65} value={v.age_max} onChange={(e) => set({ age_max: e.target.value })} className={inputClass} /></Field>
                  </div>
                )}
                <div>
                  <p className="mb-2 text-sm font-semibold">Emplacements</p>
                  <div className="mb-3 flex flex-wrap gap-2">
                    <Choice active={v.placements === "auto"} onClick={() => set({ placements: "auto" })} title="Advantage+ (automatique)" text="Recommandé par Meta" />
                    <Choice active={v.placements === "manual"} onClick={() => set({ placements: "manual" })} title="Manuels" />
                  </div>
                  {v.placements === "manual" && (
                    <div className="grid gap-2 sm:grid-cols-2">
                      {POSITIONS.map(([key, label]) => (
                        <label key={key} className="flex items-center gap-2 text-sm">
                          <input type="checkbox" checked={v.positions.includes(key)} className="h-4 w-4"
                            onChange={(e) => set({ positions: e.target.checked ? [...v.positions, key] : v.positions.filter((p) => p !== key) })} />
                          {label}
                        </label>
                      ))}
                    </div>
                  )}
                </div>
              </>
            )}

            {step === 2 && (
              <>
                <div className="flex flex-wrap gap-2">
                  <Choice active={v.creative.source === "upload"} onClick={() => setCr({ source: "upload" })} title="Nouveau visuel" text="Image ou vidéo par lien" />
                  <Choice active={v.creative.source === "social_post"} onClick={() => setCr({ source: "social_post" })} title="Publication Social Studio" text="Un post déjà publié sur la Page" />
                  <Choice active={v.creative.source === "existing_ads"} onClick={() => setCr({ source: "existing_ads" })} title="Visuels existants" text="Reprendre les photos et textes d’annonces déjà lancées" />
                </div>
                {v.creative.source === "existing_ads" ? (
                  <div className="flex flex-col gap-3">
                    <p className="text-xs text-[#5F6672]">Une publicité est créée par visuel choisi, avec la même image et le même texte, et le bouton de cette campagne.</p>
                    {reusable.length === 0 && <p className="text-sm text-[#5F6672]">Aucune publicité image synchronisée. Lancez une synchronisation depuis Connexions.</p>}
                    <div className="grid gap-2 sm:grid-cols-2">
                      {reusable.map((a) => {
                        const on = v.creative.source_ad_ids.includes(a.id);
                        return (
                          <button key={a.id} type="button" aria-pressed={on}
                            onClick={() => setCr({ source_ad_ids: on ? v.creative.source_ad_ids.filter((id) => id !== a.id) : [...v.creative.source_ad_ids, a.id] })}
                            className={clsx("flex gap-3 rounded-xl border p-2 text-left text-sm", on ? "border-[#FFC629] bg-[#FFF8DB] ring-1 ring-[#FFC629]" : "border-[#E6E8EC] bg-white")}>
                            {/* eslint-disable-next-line @next/next/no-img-element -- Meta CDN thumbnail */}
                            {a.thumbnail_url ? <img src={a.thumbnail_url} alt="" className="h-16 w-16 shrink-0 rounded-lg object-cover" /> : <span className="h-16 w-16 shrink-0 rounded-lg bg-[#EEF0F3]" />}
                            <span className="min-w-0">
                              <b className="block truncate">{a.name}</b>
                              <span className="block truncate text-xs text-[#5F6672]">{a.campaign_name}</span>
                              <span className="mt-1 line-clamp-2 block text-xs text-[#5F6672]">{a.body ?? "—"}</span>
                            </span>
                          </button>
                        );
                      })}
                    </div>
                    {leadFormPicker}
                  </div>
                ) : v.creative.source === "social_post" ? (
                  <div className="flex flex-col gap-2">
                    {(o?.social_posts ?? []).length === 0 && <p className="text-sm text-[#5F6672]">Aucune publication Facebook publiée depuis Social Studio.</p>}
                    {(o?.social_posts ?? []).map((p) => (
                      <button key={p.id} type="button" onClick={() => setCr({ object_story_id: p.platform_post_id })}
                        className={clsx("rounded-xl border p-3 text-left text-sm", v.creative.object_story_id === p.platform_post_id ? "border-[#FFC629] bg-[#FFF8DB]" : "border-[#E6E8EC] bg-white")}>
                        <b>{p.title}</b>
                        <span className="mt-1 line-clamp-2 block text-xs text-[#5F6672]">{p.caption ?? "—"}</span>
                      </button>
                    ))}
                  </div>
                ) : (
                  <>
                    <div className="flex gap-2">
                      <Choice active={v.creative.media_type === "image"} onClick={() => setCr({ media_type: "image" })} title="Image" />
                      <Choice active={v.creative.media_type === "video"} onClick={() => setCr({ media_type: "video" })} title="Vidéo" />
                    </div>
                    {v.creative.media_type === "image" ? (
                      <Field label="Lien de l’image" hint="URL publique (ex. photo du bien sur khadmatona.com)."><input value={v.creative.image_url} onChange={(e) => setCr({ image_url: e.target.value })} className={inputClass} placeholder="https://" /></Field>
                    ) : (
                      <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Lien de la vidéo"><input value={v.creative.video_url} onChange={(e) => setCr({ video_url: e.target.value })} className={inputClass} placeholder="https://" /></Field>
                        <Field label="Miniature (optionnel)"><input value={v.creative.thumbnail_url} onChange={(e) => setCr({ thumbnail_url: e.target.value })} className={inputClass} placeholder="https://" /></Field>
                      </div>
                    )}
                    <Field label="Texte principal"><textarea rows={4} value={v.creative.message} onChange={(e) => setCr({ message: e.target.value })} className={clsx(inputClass, "py-2")} /></Field>
                    <div className="grid gap-3 sm:grid-cols-2">
                      <Field label="Titre"><input value={v.creative.title} onChange={(e) => setCr({ title: e.target.value })} className={inputClass} /></Field>
                      <Field label="Description"><input value={v.creative.description} onChange={(e) => setCr({ description: e.target.value })} className={inputClass} /></Field>
                      <Field label="Bouton d’action">
                        <select value={v.creative.cta} onChange={(e) => setCr({ cta: e.target.value })} className={inputClass}>
                          {CTAS.map(([k, l]) => <option key={k} value={k}>{l}</option>)}
                        </select>
                      </Field>
                      {v.destination === "website" && <Field label="Lien de destination"><input value={v.creative.link} onChange={(e) => setCr({ link: e.target.value })} className={inputClass} /></Field>}
                      {leadFormPicker}
                    </div>
                  </>
                )}
              </>
            )}

            {step === 3 && (
              <dl className="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-[180px_1fr]">
                <dt className="text-[#5F6672]">Campagne</dt><dd className="font-semibold">{v.name}</dd>
                <dt className="text-[#5F6672]">Compte</dt><dd>{account?.name} · {currency}</dd>
                <dt className="text-[#5F6672]">Objectif</dt><dd>{OBJECTIVES.find((x) => x[0] === v.objective)?.[1]} → {DESTINATIONS[v.objective].find((x) => x[0] === v.destination)?.[1]}</dd>
                <dt className="text-[#5F6672]">Budget</dt><dd>{money(budgetCents, currency)} {v.budget_type === "daily" ? "/ jour" : "au total"}</dd>
                <dt className="text-[#5F6672]">Catégorie Logement</dt><dd>{v.housing ? "Oui" : "Non"}</dd>
                <dt className="text-[#5F6672]">Période</dt><dd>{v.start_time ? new Date(v.start_time).toLocaleString("fr-FR") : "Dès l’activation"} → {v.end_time ? new Date(v.end_time).toLocaleString("fr-FR") : "sans fin"}</dd>
                <dt className="text-[#5F6672]">Zone</dt><dd>{zoneLabel}</dd>
                <dt className="text-[#5F6672]">Âge</dt><dd>{v.housing ? "18-65+ (Logement)" : `${v.age_min}-${v.age_max}${v.age_max === "65" ? "+" : ""} ans`}</dd>
                {v.creative.source === "existing_ads" && <><dt className="text-[#5F6672]">Publicités</dt><dd>{pickedAds.map((a) => a.name).join(", ")}</dd></>}
                <dt className="text-[#5F6672]">Emplacements</dt><dd>{v.placements === "auto" ? "Advantage+" : v.positions.map((p) => POSITIONS.find((x) => x[0] === p)?.[1]).join(", ")}</dd>
                <dt className="text-[#5F6672]">Imputation</dt><dd>{ALLOCATION_LABELS[v.allocation]}{v.property_id ? ` · ${o?.properties.find((p) => p.id === v.property_id)?.title ?? ""}` : ""}</dd>
                <dt className="text-[#5F6672]">Statut à la création</dt><dd><b>EN PAUSE</b> : activation séparée avec confirmation du budget.</dd>
              </dl>
            )}

            <ErrorNote message={error} />
            <div className="flex flex-wrap justify-between gap-2 border-t border-[#EEF0F3] pt-4">
              {step > 0 ? <GhostButton onClick={() => { setError(""); setStep(step - 1); }}>Retour</GhostButton> : <Link href="/dashboard/ads/campaigns" className="text-sm font-semibold text-[#5F6672] self-center">Annuler</Link>}
              {step < 3 ? <PrimaryButton onClick={next}>Continuer</PrimaryButton> : <PrimaryButton disabled={busy} onClick={submit}>{busy ? "Création…" : "Créer en pause"}</PrimaryButton>}
            </div>
          </div>
        </Card>

        <Card title="Aperçu">
          <div className="overflow-hidden rounded-xl border border-[#E6E8EC] bg-white text-[#1A1D23]">
            <div className="flex items-center gap-2 p-3">
              <span className="grid h-8 w-8 place-items-center rounded-full bg-[#FFC629] text-xs font-bold">KG</span>
              <div className="leading-tight"><p className="text-sm font-semibold">{pages.find((p) => p.external_id === pageId)?.name ?? "Khadmatona Group"}</p><p className="text-[0.7rem] text-[#5F6672]">Sponsorisé</p></div>
            </div>
            <p className="line-clamp-4 px-3 pb-2 text-sm whitespace-pre-line">{previewText || "Votre texte principal apparaîtra ici."}</p>
            <div className="aspect-square bg-[#EEF0F3]">
              {/* eslint-disable-next-line @next/next/no-img-element -- arbitrary external creative URL */}
              {previewImage ? <img src={previewImage} alt="" className="h-full w-full object-cover" /> : <div className="grid h-full place-items-center text-xs text-[#9AA0AA]">{v.creative.source === "upload" ? "Visuel" : "Visuel de la publication"}</div>}
            </div>
            <div className="flex items-center justify-between gap-2 bg-[#F4F5F7] p-3">
              <div className="min-w-0"><p className="truncate text-sm font-semibold">{previewTitle || "Titre"}</p><p className="truncate text-xs text-[#5F6672]">{v.creative.description}</p></div>
              <span className="shrink-0 rounded-md bg-[#E4E6EB] px-3 py-1.5 text-xs font-semibold">{CTAS.find((c) => c[0] === v.creative.cta)?.[1] ?? "En savoir plus"}</span>
            </div>
          </div>
          <p className="mt-3 text-xs text-[#5F6672]">Meta vérifie chaque publicité avant diffusion. Les motifs de refus éventuels s’affichent dans la fiche campagne.</p>
        </Card>
      </div>
    </AdsShell>
  );
}
