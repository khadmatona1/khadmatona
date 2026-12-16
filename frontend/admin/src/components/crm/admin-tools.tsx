"use client";

import { IS_SHOP_EDITION } from "@/lib/edition";
import { useCallback, useEffect, useState } from "react";
import { Pencil, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import { money, num } from "@/components/ads/ads-ui";
import { getCampaigns, getCreatives } from "@/lib/ads";
import { ApiError } from "@/lib/api";
import { CRM_STATUSES } from "@/lib/crm";
import { modal } from "@/lib/modal";
import { listUsers } from "@/lib/users";
import { configureNumberWebhook, deleteWhatsAppNumber, getTeamStats, listBlacklist, listWhatsAppNumbers, saveWhatsAppNumber, unblockNumber } from "@/lib/whatsapp";
import type { User } from "@/types/api";
import type { BlacklistEntry, TeamAgentStats, WhatsAppNumber, WhatsAppProvider } from "@/types/whatsapp";

/* ---------------------------------------------------------------- Numbers */

type NumberForm = {
  id?: number;
  provider: WhatsAppProvider;
  phone_number_id: string;
  api_key: string;
  has_api_key: boolean;
  display_phone: string;
  label: string;
  brand: string;
  user_id: string;
  member_ids: number[];
};
const EMPTY: NumberForm = { provider: "ycloud", phone_number_id: "", api_key: "", has_api_key: false, display_phone: "", label: "", brand: IS_SHOP_EDITION ? "fertiman" : "", user_id: "", member_ids: [] };

const shortDate = (iso: string) => new Date(iso).toLocaleString("fr-FR", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" });

/** Where a number stands: key, webhook, first message received. */
function NumberState({ n, onRetry }: { n: WhatsAppNumber; onRetry: () => void }) {
  if (n.provider === "meta") {
    return <span className="text-xs text-text-muted">Meta Cloud API</span>;
  }
  const via = n.provider === "ycloud" ? "YCloud" : "360dialog";
  if (n.webhook_error || !n.webhook_configured_at) {
    return (
      <div className="flex flex-col gap-1 text-xs">
        <span className="font-semibold text-danger">Webhook non configuré</span>
        {n.webhook_error && <span className="text-text-muted">{n.webhook_error}</span>}
        <button type="button" className="self-start font-semibold text-[#16A34A] hover:underline" onClick={onRetry}>
          Réessayer
        </button>
      </div>
    );
  }
  return (
    <div className="flex flex-col gap-0.5 text-xs">
      <span className="font-semibold text-[#16A34A]">● Connecté ({via})</span>
      <span className="text-text-muted">
        {n.last_webhook_at ? `Dernier message reçu ${shortDate(n.last_webhook_at)}` : "En attente du premier message"}
      </span>
    </div>
  );
}

function NumbersManager() {
  const [numbers, setNumbers] = useState<WhatsAppNumber[] | null>(null);
  const [users, setUsers] = useState<User[]>([]);
  const [form, setForm] = useState<NumberForm>(EMPTY);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => {
    listWhatsAppNumbers().then(setNumbers).catch(() => setNumbers([]));
  }, []);

  useEffect(() => {
    load();
    Promise.all([listUsers({ role: "Commercial", perPage: 100 }), listUsers({ role: "SeniorCommercial", perPage: 100 })])
      .then(([a, b]) => setUsers([...a.users, ...b.users]))
      .catch(() => {});
  }, [load]);

  async function save() {
    setSaving(true);
    setError(null);
    try {
      await saveWhatsAppNumber(
        {
          provider: form.provider,
          phone_number_id: form.phone_number_id.trim() || undefined,
          api_key: form.provider !== "meta" && form.api_key.trim() ? form.api_key.trim() : undefined,
          display_phone: form.display_phone.trim() || undefined,
          label: form.label.trim() || undefined,
          brand: form.brand || null,
          user_id: form.user_id ? Number(form.user_id) : null,
          member_ids: form.member_ids.filter((id) => String(id) !== form.user_id),
        },
        form.id,
      );
      setForm(EMPTY);
      load();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : "Enregistrement impossible.");
    } finally {
      setSaving(false);
    }
  }

  async function retryWebhook(n: WhatsAppNumber) {
    setError(null);
    try {
      await configureNumberWebhook(n.id);
      load();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : "Configuration impossible.");
    }
  }

  async function remove(n: WhatsAppNumber) {
    if (!window.confirm(`Retirer le numéro ${n.display_phone ?? n.phone_number_id ?? ""} ?`)) return;
    try {
      await deleteWhatsAppNumber(n.id);
      load();
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : "Suppression impossible.");
    }
  }

  const input = "rounded-md border border-border-strong bg-surface px-3 py-2 text-sm font-normal text-text";

  return (
    <div className="ads-light flex w-full max-w-2xl flex-col gap-4 rounded-xl bg-white p-1 text-[#1A1D23]">
      <div>
        <h2 className="font-display text-xl font-semibold text-text">Numéros WhatsApp</h2>
        <p className="mt-1 text-sm text-text-muted">
          Chaque numéro a sa commerciale, et peut être partagé avec d’autres : toutes voient et répondent à ses conversations. Les
          réponses partent de ce numéro. Un numéro qui reste sur l’application WhatsApp Business du téléphone se branche par YCloud : indique le numéro et
          colle la clé API, le CRM se connecte tout seul.
        </p>
      </div>

      <div className="overflow-x-auto rounded-lg border border-border">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs uppercase text-text-muted">
            <tr>
              <th className="px-3 py-2">Numéro</th>
              <th className="px-3 py-2">Connexion</th>
              <th className="px-3 py-2">Commerciale</th>
              <th className="px-3 py-2" />
            </tr>
          </thead>
          <tbody>
            {numbers === null && (
              <tr>
                <td colSpan={4} className="px-3 py-4 text-text-muted">Chargement…</td>
              </tr>
            )}
            {numbers?.length === 0 && (
              <tr>
                <td colSpan={4} className="px-3 py-4 text-text-muted">
                  Aucun numéro ajouté. Le numéro principal configuré sur le serveur reste actif.
                </td>
              </tr>
            )}
            {numbers?.map((n) => (
              <tr key={n.id} className="border-t border-border">
                <td className="px-3 py-2">
                  <div className="font-semibold text-text">{n.display_phone ?? "—"}</div>
                  {n.label && <div className="text-xs text-text-muted">{n.label}</div>}
                  {n.brand && <div className="text-xs font-bold uppercase text-gold-primary">{n.brand}</div>}
                </td>
                <td className="px-3 py-2">
                  <NumberState n={n} onRetry={() => retryWebhook(n)} />
                </td>
                <td className="px-3 py-2">
                  {n.user_name ?? <span className="text-text-muted">Non attribué</span>}
                  {n.member_names.length > 0 && <div className="text-xs text-text-muted">+ {n.member_names.join(", ")}</div>}
                </td>
                <td className="px-3 py-2 text-right">
                  <button
                    type="button"
                    aria-label="Modifier"
                    className="rounded p-1.5 text-text-muted hover:bg-surface-muted"
                    onClick={() =>
                      setForm({
                        id: n.id,
                        provider: n.provider,
                        phone_number_id: n.phone_number_id ?? "",
                        api_key: "",
                        has_api_key: n.has_api_key,
                        display_phone: n.display_phone ?? "",
                        label: n.label ?? "",
                        brand: n.brand ?? "",
                        user_id: n.user_id ? String(n.user_id) : "",
                        member_ids: n.member_ids ?? [],
                      })
                    }
                  >
                    <Pencil className="h-4 w-4" />
                  </button>
                  <button
                    type="button"
                    aria-label="Supprimer"
                    className="rounded p-1.5 text-text-muted hover:bg-surface-muted"
                    onClick={() => remove(n)}
                  >
                    <Trash2 className="h-4 w-4" />
                  </button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      <div className="flex flex-col gap-3 rounded-lg border border-border p-4">
        <h3 className="text-sm font-semibold text-text">{form.id ? "Modifier le numéro" : "Ajouter un numéro"}</h3>
        <div className="flex flex-wrap gap-2">
          {(
            [
              { value: "ycloud", label: "YCloud (app WhatsApp Business sur le téléphone)" },
              { value: "meta", label: "Meta Cloud API" },
              { value: "360dialog", label: "360dialog" },
            ] as const
          ).map((p) => (
            <button
              key={p.value}
              type="button"
              onClick={() => setForm({ ...form, provider: p.value })}
              className={`rounded-full px-3 py-1.5 text-xs font-semibold ${form.provider === p.value ? "bg-[#16A34A] text-white" : "bg-surface-muted text-text-muted hover:text-text"}`}
            >
              {p.label}
            </button>
          ))}
        </div>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <label className="flex flex-col gap-1 text-xs font-semibold text-text">
            {form.provider === "ycloud" ? "Numéro WhatsApp" : "Numéro affiché"}
            <input className={input} placeholder="+212 6…" value={form.display_phone} onChange={(e) => setForm({ ...form, display_phone: e.target.value })} />
          </label>
          {form.provider !== "meta" ? (
            <label className="flex flex-col gap-1 text-xs font-semibold text-text">
              Clé API {form.provider === "ycloud" ? "YCloud" : "360dialog"}
              <input
                className={input}
                type="password"
                autoComplete="off"
                placeholder={
                  form.has_api_key
                    ? "Clé enregistrée (laisser vide pour la garder)"
                    : form.provider === "ycloud"
                      ? "YCloud › Developers › API Keys"
                      : "Hub 360dialog › numéro › API key"
                }
                value={form.api_key}
                onChange={(e) => setForm({ ...form, api_key: e.target.value })}
              />
            </label>
          ) : (
            <label className="flex flex-col gap-1 text-xs font-semibold text-text">
              Phone Number ID (Meta)
              <input className={input} inputMode="numeric" placeholder="1234567890…" value={form.phone_number_id} onChange={(e) => setForm({ ...form, phone_number_id: e.target.value })} />
            </label>
          )}
          <label className="flex flex-col gap-1 text-xs font-semibold text-text">
            Commerciale
            <select className={input} value={form.user_id} onChange={(e) => setForm({ ...form, user_id: e.target.value })}>
              <option value="">Non attribué</option>
              {users.map((u) => (
                <option key={u.id} value={u.id}>
                  {u.name}
                </option>
              ))}
            </select>
          </label>
          <div className="flex flex-col gap-1 text-xs font-semibold text-text sm:col-span-2">
            Partagé avec (elles voient et répondent à toutes les conversations de ce numéro)
            <div className="flex flex-wrap gap-2">
              {users.filter((u) => String(u.id) !== form.user_id).length === 0 && (
                <span className="font-normal text-text-muted">Aucune autre commerciale.</span>
              )}
              {users
                .filter((u) => String(u.id) !== form.user_id)
                .map((u) => {
                  const on = form.member_ids.includes(u.id);
                  return (
                    <button
                      key={u.id}
                      type="button"
                      aria-pressed={on}
                      onClick={() =>
                        setForm({ ...form, member_ids: on ? form.member_ids.filter((id) => id !== u.id) : [...form.member_ids, u.id] })
                      }
                      className={`rounded-full px-3 py-1.5 text-xs font-semibold ${on ? "bg-[#16A34A] text-white" : "bg-surface-muted text-text-muted hover:text-text"}`}
                    >
                      {on ? "✓ " : ""}
                      {u.name}
                    </button>
                  );
                })}
            </div>
          </div>
          <label className="flex flex-col gap-1 text-xs font-semibold text-text">
            Note (facultatif)
            <input className={input} placeholder="Ex. numéro des pubs" value={form.label} onChange={(e) => setForm({ ...form, label: e.target.value })} />
          </label>
          <label className="flex flex-col gap-1 text-xs font-semibold text-text">
            Activité
            <select className={input} value={form.brand} onChange={(e) => setForm({ ...form, brand: e.target.value })}>
              {!IS_SHOP_EDITION && <option value="">Khadmatona (immobilier)</option>}
              <option value="fertiman">Fertiman (boutique, bot de commandes)</option>
              <option value="biofert">Biofert (boutique, bot de commandes)</option>
            </select>
          </label>
        </div>
        {error && <p className="text-sm text-danger">{error}</p>}
        <div className="flex justify-end gap-2">
          {form.id && (
            <Button variant="tertiary" onClick={() => setForm(EMPTY)}>
              Annuler
            </Button>
          )}
          <Button
            onClick={save}
            disabled={
              saving ||
              (form.provider === "meta"
                ? !/^\d{6,30}$/.test(form.phone_number_id.trim())
                : (!form.has_api_key && form.api_key.trim().length < 10) || (form.provider === "ycloud" && form.display_phone.trim().length < 8))
            }
          >
            {form.id ? "Enregistrer" : "Ajouter"}
          </Button>
        </div>
      </div>
    </div>
  );
}

export function openNumbersManager() {
  modal.custom({ content: <NumbersManager /> });
}

/* -------------------------------------------------------------- Creatives */

const PERIODS = [
  { days: 7, label: "7 jours" },
  { days: 30, label: "30 jours" },
  { days: 90, label: "90 jours" },
];

const iso = (d: Date) => d.toISOString().slice(0, 10);

/** The pipeline columns shown for each créative / campagne (qualifié and disqualifié get their own). */
const PIPELINE = CRM_STATUSES.filter((s) => !["qualifie", "disqualifie"].includes(s.value));

type Row = {
  key: string;
  name: string;
  sub: string | null;
  thumb: string | null;
  conversations: number;
  messages: number;
  crm: Partial<Record<string, number>>;
  qualified: number;
  disqualified: number;
  spend: number;
  cpq: number | null;
};

function CreativesCrm() {
  const [days, setDays] = useState(30);
  const [view, setView] = useState<"creatives" | "campaigns">("creatives");
  const key = `${view}-${days}`;
  const [result, setResult] = useState<{ key: string; rows: Row[] | null; error: string | null }>({ key: "", rows: null, error: null });
  const rows = result.key === key ? result.rows : null;
  const error = result.key === key ? result.error : null;

  useEffect(() => {
    let cancelled = false;
    const to = new Date();
    const from = new Date(Date.now() - (days - 1) * 86400000);
    const filters = { from: iso(from), to: iso(to) };
    const request: Promise<Row[]> =
      view === "creatives"
        ? getCreatives(filters).then((list) =>
            list.map((c) => ({
              key: c.key,
              name: c.name,
              sub: c.campaign,
              thumb: c.thumbnail_url,
              conversations: c.conversations,
              messages: c.messages_received ?? 0,
              crm: c.crm ?? {},
              qualified: c.qualified,
              disqualified: c.disqualified,
              spend: c.spend_mad_cents,
              cpq: c.cost_per_qualified_cents,
            })),
          )
        : getCampaigns(filters).then((list) =>
            list.map((c) => ({
              key: String(c.id),
              name: c.name,
              sub: c.account,
              thumb: null,
              conversations: c.conversations,
              messages: c.messages_received ?? 0,
              crm: c.crm ?? {},
              qualified: c.qualified,
              disqualified: c.disqualified ?? 0,
              spend: c.spend_mad_cents,
              cpq: c.cost_per_qualified_cents,
            })),
          );
    request
      .then((r) => !cancelled && setResult({ key, rows: r.sort((a, b) => b.conversations - a.conversations), error: null }))
      .catch((caught) => !cancelled && setResult({ key, rows: null, error: caught instanceof ApiError ? caught.message : "Chargement impossible." }));
    return () => {
      cancelled = true;
    };
  }, [days, view, key]);

  const chip = (active: boolean) =>
    `rounded-full px-3 py-1.5 text-xs font-semibold ${active ? "bg-text text-surface" : "bg-surface-muted text-text-muted hover:text-text"}`;

  return (
    <div className="ads-light flex w-full min-w-0 flex-col gap-4 rounded-xl bg-white p-1 text-[#1A1D23]">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="font-display text-xl font-semibold text-text">Créatives et campagnes</h2>
          <p className="mt-1 text-sm text-text-muted">
            Ce que chaque pub a ramené dans le CRM : conversations, messages, et où en sont les clients. Visible par l’admin uniquement.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <button type="button" className={chip(view === "creatives")} onClick={() => setView("creatives")}>
            Créatives
          </button>
          <button type="button" className={chip(view === "campaigns")} onClick={() => setView("campaigns")}>
            Campagnes
          </button>
          <span className="mx-1 w-px bg-border" />
          {PERIODS.map((p) => (
            <button key={p.days} type="button" className={chip(days === p.days)} onClick={() => setDays(p.days)}>
              {p.label}
            </button>
          ))}
        </div>
      </div>

      <div className="max-h-[65vh] overflow-auto rounded-lg border border-border">
        <table className="w-full text-sm">
          <thead className="sticky top-0 bg-surface-muted text-left text-xs text-text-muted">
            <tr>
              <th className="px-3 py-2">{view === "creatives" ? "Créative" : "Campagne"}</th>
              <th className="px-3 py-2 text-right">Conversations</th>
              <th className="px-3 py-2 text-right">Messages reçus</th>
              {PIPELINE.map((s) => (
                <th key={s.value} className="px-2 py-2 text-right" style={{ color: s.color }}>
                  {s.label}
                </th>
              ))}
              <th className="px-3 py-2 text-right text-[#16A34A]">Qualifiés</th>
              <th className="px-3 py-2 text-right text-[#52525B]">Déchets</th>
              <th className="px-3 py-2 text-right">Dépense</th>
              <th className="px-3 py-2 text-right">Coût / qualifié</th>
            </tr>
          </thead>
          <tbody>
            {error && (
              <tr>
                <td colSpan={PIPELINE.length + 7} className="px-3 py-4 text-danger">{error}</td>
              </tr>
            )}
            {!error && rows === null && (
              <tr>
                <td colSpan={PIPELINE.length + 7} className="px-3 py-4 text-text-muted">Chargement…</td>
              </tr>
            )}
            {rows?.length === 0 && (
              <tr>
                <td colSpan={PIPELINE.length + 7} className="px-3 py-4 text-text-muted">Aucune donnée sur cette période.</td>
              </tr>
            )}
            {rows?.map((r) => {
              const total = r.qualified + r.disqualified;
              const junkRate = total ? Math.round((r.disqualified / total) * 100) : null;
              return (
                <tr key={r.key} className="border-t border-border align-middle">
                  <td className="px-3 py-2">
                    <div className="flex items-center gap-2">
                      {r.thumb && (
                        // eslint-disable-next-line @next/next/no-img-element
                        <img src={r.thumb} alt="" className="h-9 w-9 shrink-0 rounded object-cover" />
                      )}
                      <div className="min-w-0">
                        <div className="max-w-[16rem] truncate font-semibold text-text" title={r.name}>{r.name}</div>
                        {r.sub && <div className="max-w-[16rem] truncate text-xs text-text-muted">{r.sub}</div>}
                      </div>
                    </div>
                  </td>
                  <td className="px-3 py-2 text-right">{num(r.conversations)}</td>
                  <td className="px-3 py-2 text-right">{num(r.messages)}</td>
                  {PIPELINE.map((s) => (
                    <td key={s.value} className="px-2 py-2 text-right text-text-muted">{num(r.crm[s.value] ?? 0)}</td>
                  ))}
                  <td className="px-3 py-2 text-right font-semibold text-[#16A34A]">{num(r.qualified)}</td>
                  <td className="px-3 py-2 text-right font-semibold text-[#52525B]">
                    {num(r.disqualified)}
                    {junkRate !== null && <span className="ms-1 text-xs font-normal text-text-muted">({junkRate} %)</span>}
                  </td>
                  <td className="px-3 py-2 text-right">{money(r.spend)}</td>
                  <td className="px-3 py-2 text-right font-semibold">{money(r.cpq)}</td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      <p className="text-xs text-text-muted">
        Qualifié et Disqualifié sont envoyés à Meta (CAPI) pour que les pubs apprennent quels clients sont bons.
      </p>
    </div>
  );
}

export function openCreativesCrm() {
  modal.custom({ content: <CreativesCrm />, wide: true });
}

/* ------------------------------------------------------------------ Team */

const TEAM_STATUSES = CRM_STATUSES.filter((s) => ["reporte", "suivi", "qualifie", "disqualifie"].includes(s.value));

function TeamStats() {
  const [days, setDays] = useState(30);
  const [result, setResult] = useState<{ days: number; agents: TeamAgentStats[] } | null>(null);

  useEffect(() => {
    let cancelled = false;
    getTeamStats(days)
      .then((r) => !cancelled && setResult(r))
      .catch(() => !cancelled && setResult({ days, agents: [] }));
    return () => {
      cancelled = true;
    };
  }, [days]);

  const agents = result?.days === days ? result.agents : null;
  const speed = (m: number | null) => (m === null ? "—" : m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, "0")}`);

  return (
    <div className="ads-light flex w-full min-w-0 flex-col gap-4 rounded-xl bg-white p-1 text-[#1A1D23]">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="font-display text-xl font-semibold">Équipe : rapidité et résultats</h2>
          <p className="mt-1 text-sm text-text-muted">
            Temps entre le premier message du client et la première réponse. L’admin est alerté quand un client attend plus de 15 minutes.
          </p>
        </div>
        <div className="flex gap-1.5">
          {PERIODS.map((p) => (
            <button
              key={p.days}
              type="button"
              onClick={() => setDays(p.days)}
              className={`rounded-full px-3 py-1.5 text-xs font-semibold ${days === p.days ? "bg-text text-surface" : "bg-surface-muted text-text-muted"}`}
            >
              {p.label}
            </button>
          ))}
        </div>
      </div>
      <div className="overflow-x-auto rounded-lg border border-border">
        <table className="w-full text-sm">
          <thead className="bg-surface-muted text-left text-xs text-text-muted">
            <tr>
              <th className="px-3 py-2">Commerciale</th>
              <th className="px-3 py-2 text-right">Conversations</th>
              <th className="px-3 py-2 text-right">1re réponse (moyenne)</th>
              <th className="px-3 py-2 text-right">Répondu en 15 min</th>
              <th className="px-3 py-2 text-right">Clients qui attendent</th>
              {TEAM_STATUSES.map((s) => (
                <th key={s.value} className="px-2 py-2 text-right" style={{ color: s.color }}>
                  {s.short}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {agents === null && (
              <tr>
                <td colSpan={TEAM_STATUSES.length + 5} className="px-3 py-4 text-text-muted">Chargement…</td>
              </tr>
            )}
            {agents?.length === 0 && (
              <tr>
                <td colSpan={TEAM_STATUSES.length + 5} className="px-3 py-4 text-text-muted">Aucune conversation sur cette période.</td>
              </tr>
            )}
            {agents?.map((a) => (
              <tr key={a.user_id} className="border-t border-border">
                <td className="px-3 py-2 font-semibold">{a.name}</td>
                <td className="px-3 py-2 text-right">{num(a.conversations)}</td>
                <td
                  className="px-3 py-2 text-right font-bold"
                  style={{ color: a.avg_first_reply_minutes === null ? undefined : a.avg_first_reply_minutes <= 15 ? "#16A34A" : a.avg_first_reply_minutes <= 60 ? "#D97706" : "#DC2626" }}
                >
                  {speed(a.avg_first_reply_minutes)}
                </td>
                <td className="px-3 py-2 text-right">{a.replied_within_15 === null ? "—" : `${a.replied_within_15} %`}</td>
                <td className="px-3 py-2 text-right font-bold" style={{ color: a.waiting_now > 0 ? "#DC2626" : undefined }}>
                  {a.waiting_now}
                </td>
                {TEAM_STATUSES.map((s) => (
                  <td key={s.value} className="px-2 py-2 text-right text-text-muted">
                    {num(a.statuses[s.value] ?? 0)}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  );
}

export function openTeamStats() {
  modal.custom({ content: <TeamStats />, wide: true });
}

/* ------------------------------------------------------------- Blacklist */

function Blacklist() {
  const [entries, setEntries] = useState<BlacklistEntry[] | null>(null);
  const load = useCallback(() => {
    listBlacklist().then(setEntries).catch(() => setEntries([]));
  }, []);
  useEffect(load, [load]);

  return (
    <div className="ads-light flex w-full min-w-0 flex-col gap-4 rounded-xl bg-white p-1 text-[#1A1D23]">
      <div>
        <h2 className="font-display text-xl font-semibold">Numéros bloqués</h2>
        <p className="mt-1 text-sm text-text-muted">Les messages de ces numéros n’arrivent plus dans le CRM. Débloquer les fait réapparaître.</p>
      </div>
      <ul className="max-h-[60vh] overflow-y-auto rounded-lg border border-border">
        {entries === null && <li className="p-3 text-sm text-text-muted">Chargement…</li>}
        {entries?.length === 0 && <li className="p-3 text-sm text-text-muted">Aucun numéro bloqué.</li>}
        {entries?.map((e) => (
          <li key={e.id} className="flex items-center gap-3 border-b border-border px-3 py-2.5 last:border-b-0">
            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-semibold">
                {e.contact_name ?? "—"} <bdi dir="ltr" className="font-normal text-text-muted">+{e.wa_id}</bdi>
              </p>
              <p className="text-xs text-text-muted">
                {e.reason ?? "Spam"} · bloqué par {e.blocked_by ?? "—"}
              </p>
            </div>
            <button
              type="button"
              onClick={() => unblockNumber(e.id).then(load).catch(() => modal.error("Déblocage impossible."))}
              className="rounded-lg border border-border px-3 py-1.5 text-xs font-semibold"
            >
              Débloquer
            </button>
          </li>
        ))}
      </ul>
    </div>
  );
}

export function openBlacklist() {
  modal.custom({ content: <Blacklist /> });
}
