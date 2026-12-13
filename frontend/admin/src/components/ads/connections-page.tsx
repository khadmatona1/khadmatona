"use client";

import { useEffect, useRef, useState } from "react";
import { useRouter, useSearchParams } from "next/navigation";
import { CheckCircle2, XCircle } from "lucide-react";
import {
  completeAuth, connectToken, disconnect, getAuthUrl, getConnection, getLogs, platformApi, refreshConnection, saveSettings, type AdPlatform,
} from "@/lib/ads";
import { modal } from "@/lib/modal";
import { Skeleton } from "@/components/ui/skeleton";
import type { AdsSettings, ConnectionStatus, PlatformStatus } from "@/types/ads";
import {
  AdsShell, Card, ErrorNote, GhostButton, Pill, PlatformLogo, PrimaryButton, Sheet, dateTime, inputClass, money, useAdsRole, useLoader, adsModal,
} from "./ads-ui";

const PERMISSION_HELP: Record<string, string> = {
  ads_management: "Créer et modifier les campagnes",
  ads_read: "Lire les statistiques",
  business_management: "Accéder au Business Portfolio",
  pages_show_list: "Lister les Pages",
  pages_read_engagement: "Lire les publications de la Page",
  pages_manage_ads: "Diffuser des pubs depuis la Page",
  pages_manage_metadata: "Recevoir les webhooks de la Page",
  leads_retrieval: "Récupérer les formulaires Lead Ads",
  instagram_basic: "Utiliser le compte Instagram",
  whatsapp_business_management: "Lier les numéros WhatsApp",
};

const ASSET_LABEL: Record<string, string> = { page: "Page Facebook", instagram: "Instagram", whatsapp: "Numéro WhatsApp", pixel: "Pixel / dataset" };
const ASSET_LOGO: Record<string, string> = { page: "facebook", instagram: "instagram", whatsapp: "whatsapp", pixel: "meta" };

function errorText(e: unknown) {
  return e instanceof Error ? e.message : "Action impossible";
}

function TokenForm({ onDone }: { onDone: (s: ConnectionStatus) => void }) {
  const [token, setToken] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  return (
    <div className="flex flex-col gap-3 text-sm">
      <p>Collez le token d’un <b>utilisateur système</b> du Business Portfolio (Paramètres de l’entreprise › Utilisateurs système), avec les autorisations ads_management et ads_read. Il est chiffré et reste côté serveur.</p>
      <textarea rows={4} value={token} onChange={(e) => setToken(e.target.value)} className={`${inputClass} py-2 font-mono text-xs`} />
      <ErrorNote message={error} />
      <div className="flex justify-end gap-2">
        <GhostButton onClick={() => modal.close()}>Annuler</GhostButton>
        <PrimaryButton disabled={busy || token.trim().length < 20} onClick={async () => {
          setBusy(true); setError("");
          try { onDone(await connectToken(token.trim())); modal.close(); } catch (e) { setError(errorText(e)); } finally { setBusy(false); }
        }}>Connecter</PrimaryButton>
      </div>
    </div>
  );
}

function SettingsForm({ status, onSaved }: { status: ConnectionStatus; onSaved: (s: ConnectionStatus) => void }) {
  const s = status.connection!.settings;
  const [v, setV] = useState<AdsSettings>(s);
  const [fx, setFx] = useState<Record<number, string>>(() => Object.fromEntries(status.accounts.map((a) => [a.id, String(a.fx_rate_to_mad)])));
  const [selected, setSelected] = useState<Record<number, boolean>>(() => Object.fromEntries(status.accounts.map((a) => [a.id, a.is_selected])));
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [saved, setSaved] = useState(false);
  const pages = status.assets.filter((a) => a.type === "page");
  const igs = status.assets.filter((a) => a.type === "instagram");
  const was = status.assets.filter((a) => a.type === "whatsapp");
  const pixels = status.assets.filter((a) => a.type === "pixel");

  const pick = (label: string, key: keyof AdsSettings, list: typeof pages) => (
    <label className="flex flex-col gap-1 text-sm font-semibold">{label}
      <select value={(v[key] as string | null) ?? ""} onChange={(e) => setV({ ...v, [key]: e.target.value || null })} className={inputClass}>
        <option value="">—</option>
        {list.map((a) => <option key={a.external_id} value={a.external_id}>{a.name}</option>)}
      </select>
    </label>
  );

  return (
    <div className="flex flex-col gap-5">
      <div>
        <h3 className="mb-2 text-sm font-semibold">Comptes publicitaires suivis et taux de change</h3>
        <Sheet minWidth={640}>
          <thead><tr><th>Suivi</th><th>Compte</th><th>Devise</th><th>1 unité = … DH</th></tr></thead>
          <tbody>
            {status.accounts.map((a) => (
              <tr key={a.id}>
                <td><input type="checkbox" aria-label={`Suivre ${a.name}`} checked={selected[a.id] ?? false} onChange={(e) => setSelected({ ...selected, [a.id]: e.target.checked })} className="h-4 w-4" /></td>
                <td>{a.name}</td>
                <td>{a.currency}</td>
                <td>{a.currency === "MAD" ? "1" : <input type="number" step="0.0001" min="0.0001" value={fx[a.id] ?? "1"} onChange={(e) => setFx({ ...fx, [a.id]: e.target.value })} className="w-28 rounded border border-[#DADDE3] px-2 py-1" />}</td>
              </tr>
            ))}
          </tbody>
        </Sheet>
        <p className="mt-1 text-xs text-[#5F6672]">Les dépenses en devise étrangère sont converties en DH avec ce taux pour les totaux et la Finance.</p>
      </div>
      <div className="grid gap-3 sm:grid-cols-3">
        {pick("Page par défaut", "default_page_id", pages)}
        {pick("Instagram par défaut", "default_instagram_id", igs)}
        {pick("WhatsApp par défaut", "default_whatsapp_id", was)}
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <label className="flex flex-col gap-1 text-sm font-semibold">Alerte : dépense sans lead qualifié (DH)
          <input type="number" min={0} value={v.alert_spend_without_qualified / 100} onChange={(e) => setV({ ...v, alert_spend_without_qualified: Math.round(Number(e.target.value) * 100) })} className={inputClass} />
        </label>
        <label className="flex flex-col gap-1 text-sm font-semibold">Alerte : coût par lead qualifié maximal (DH)
          <input type="number" min={0} value={v.alert_max_cost_per_qualified / 100} onChange={(e) => setV({ ...v, alert_max_cost_per_qualified: Math.round(Number(e.target.value) * 100) })} className={inputClass} />
        </label>
      </div>
      <div className="rounded-xl border border-[#E6E8EC] p-3">
        <label className="flex items-start gap-2 text-sm">
          <input type="checkbox" checked={v.capi_enabled} onChange={(e) => setV({ ...v, capi_enabled: e.target.checked })} className="mt-0.5 h-4 w-4" />
          <span><b>Conversions API (CAPI)</b><br /><span className="text-xs text-[#5F6672]">Renvoie à Meta les étapes CRM (lead qualifié, RDV, visite, contrat) pour optimiser la diffusion. Téléphone et e-mail sont hachés en SHA-256, un identifiant d’événement unique évite les doublons.</span></span>
        </label>
        {v.capi_enabled && <div className="mt-3 max-w-sm">{pick("Dataset / Pixel", "capi_dataset_id", pixels)}</div>}
      </div>
      <ErrorNote message={error} />
      <div className="flex items-center justify-end gap-3">
        {saved && <span className="text-xs text-[#2E6B3F]">Enregistré</span>}
        <PrimaryButton disabled={busy} onClick={async () => {
          setBusy(true); setError(""); setSaved(false);
          try {
            onSaved(await saveSettings({
              ...v,
              accounts: status.accounts.map((a) => ({ id: a.id, is_selected: selected[a.id] ?? false, ...(a.currency === "MAD" ? {} : { fx_rate_to_mad: Number(fx[a.id] || 1) }) })),
            }));
            setSaved(true);
          } catch (e) { setError(errorText(e)); } finally { setBusy(false); }
        }}>Enregistrer les paramètres</PrimaryButton>
      </div>
    </div>
  );
}

function statusPill(status: "connected" | "needs_reconnect" | "error") {
  return status === "connected" ? <Pill tone="green">Connecté</Pill> : status === "needs_reconnect" ? <Pill tone="yellow">Reconnexion requise</Pill> : <Pill tone="red">Erreur</Pill>;
}

const PLATFORM_CARD: Record<AdPlatform, { name: string; login: string; env: string; intro: string; manager: string; footer: string }> = {
  google: {
    name: "Google Ads", login: "Se connecter avec Google", env: "GOOGLE_ADS_CLIENT_ID, GOOGLE_ADS_CLIENT_SECRET et GOOGLE_ADS_DEVELOPER_TOKEN",
    intro: "Connectez le compte Google qui administre Google Ads (directement ou via un compte administrateur MCC) pour importer campagnes, annonces et dépenses dans le tableau de bord.",
    manager: "Google Ads", footer: "Google Ads",
  },
  tiktok: {
    name: "TikTok Ads", login: "Se connecter avec TikTok", env: "TIKTOK_ADS_APP_ID et TIKTOK_ADS_SECRET",
    intro: "Autorisez l’application Khadmatona sur votre compte TikTok Ads Manager pour importer campagnes, annonces et dépenses dans le tableau de bord.",
    manager: "TikTok Ads Manager", footer: "TikTok Ads Manager",
  },
};

function PlatformCard({ platform, onChanged }: { platform: AdPlatform; onChanged: () => void }) {
  const { isAdmin, canManage } = useAdsRole();
  const cfg = PLATFORM_CARD[platform];
  const apiP = platformApi(platform);
  const loaded = useLoader(`${platform}-connection`, () => apiP.status());
  const [override, setOverride] = useState<PlatformStatus | null>(null);
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState("");
  const [fx, setFx] = useState<Record<number, string>>({});
  const [selected, setSelected] = useState<Record<number, boolean>>({});
  const g = override ?? loaded.data;

  async function run(fn: () => Promise<PlatformStatus>) {
    setBusy(true); setNote("");
    try { setOverride(await fn()); onChanged(); } catch (e) { modal.error(errorText(e)); } finally { setBusy(false); }
  }

  async function login() {
    setBusy(true);
    try { window.location.href = (await apiP.authUrl()).url; } catch (e) { modal.error(errorText(e)); setBusy(false); }
  }

  async function sync() {
    setBusy(true); setNote("");
    try {
      const r = await apiP.sync();
      setNote(`${r.campaigns} campagnes, ${r.ads} annonces, ${r.insight_rows} lignes de statistiques importées.`);
      setOverride(await apiP.status()); onChanged();
    } catch (e) { modal.error(errorText(e)); } finally { setBusy(false); }
  }

  return (
    <Card title={<span className="flex items-center gap-2"><PlatformLogo platform={platform} size={22} />{cfg.name}</span>}
      action={g?.connected && <div className="flex flex-wrap gap-2">
        {canManage && <GhostButton disabled={busy} onClick={sync}>Synchroniser maintenant</GhostButton>}
        {canManage && <GhostButton disabled={busy} onClick={() => run(apiP.refresh)}>Actualiser les comptes</GhostButton>}
        {isAdmin && <GhostButton disabled={busy} onClick={() => modal.confirm({ message: `Déconnecter ${cfg.name} ? Les statistiques déjà synchronisées sont conservées.`, confirmLabel: "Déconnecter", cancelLabel: "Annuler", onConfirm: () => run(apiP.disconnect) })}>Déconnecter</GhostButton>}
      </div>}>
      <ErrorNote message={loaded.error} />
      {!g ? <Skeleton className="h-32 rounded-2xl" /> : (
        <div className="flex flex-col gap-4 text-sm">
          {!g.configured && (
            <div className="rounded-xl bg-[#FDECEA] px-3 py-2 text-[#B3261E]">
              {cfg.name} n’est pas configuré sur le serveur : {cfg.env}.
              <br />Adresse de retour à autoriser dans l’application : <code className="text-xs">{g.redirect_uri}</code>
            </div>
          )}
          {!g.connected || !g.connection ? (
            <>
              <p>{cfg.intro}</p>
              {isAdmin ? <div><PrimaryButton disabled={busy || !g.configured} onClick={login}>{cfg.login}</PrimaryButton></div>
                : <p className="text-[#5F6672]">Seul l’administrateur peut connecter le compte.</p>}
            </>
          ) : (
            <>
              <dl className="grid grid-cols-[150px_1fr] gap-y-1.5">
                <dt className="text-[#5F6672]">Statut</dt><dd>{statusPill(g.connection.status)}</dd>
                {platform === "google" && <><dt className="text-[#5F6672]">Compte administrateur</dt><dd>{g.connection.manager_name ? `${g.connection.manager_name} (${g.connection.manager_id})` : "Accès direct"}</dd></>}
                <dt className="text-[#5F6672]">Connecté le</dt><dd>{dateTime(g.connection.connected_at)}</dd>
                <dt className="text-[#5F6672]">Dernière synchro</dt><dd>{dateTime(g.connection.last_synced_at)}</dd>
                {g.connection.last_error && <><dt className="text-[#5F6672]">Dernière erreur</dt><dd className="text-[#B3261E]">{g.connection.last_error}</dd></>}
              </dl>
              {g.connection.status === "needs_reconnect" && isAdmin && <div><PrimaryButton disabled={busy} onClick={login}>Reconnecter {cfg.name}</PrimaryButton></div>}
              {note && <p className="text-xs text-[#2E6B3F]">{note}</p>}
              {g.accounts.length === 0 ? <p className="text-[#5F6672]">Aucun compte {cfg.name} accessible avec cette connexion.</p> : (
                <>
                  <Sheet minWidth={720}>
                    <thead><tr><th>Suivi</th><th>Compte</th><th>ID</th><th>Devise</th><th>1 unité = … DH</th><th>Statut</th><th>Dernière synchro</th></tr></thead>
                    <tbody>
                      {g.accounts.map((a) => (
                        <tr key={a.id}>
                          <td><input type="checkbox" aria-label={`Suivre ${a.name}`} disabled={!isAdmin} checked={selected[a.id] ?? a.is_selected} onChange={(e) => setSelected({ ...selected, [a.id]: e.target.checked })} className="h-4 w-4" /></td>
                          <td className="font-semibold">{a.name}</td><td className="font-mono text-xs">{a.external_id}</td><td>{a.currency}</td>
                          <td>{a.currency === "MAD" ? "1" : <input type="number" step="0.0001" min="0.0001" disabled={!isAdmin} value={fx[a.id] ?? String(a.fx_rate_to_mad)} onChange={(e) => setFx({ ...fx, [a.id]: e.target.value })} className="w-28 rounded border border-[#DADDE3] px-2 py-1" />}</td>
                          <td>{a.active ? <Pill tone="green">Actif</Pill> : <Pill tone="red">Désactivé</Pill>}</td>
                          <td>{dateTime(a.last_synced_at)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </Sheet>
                  {isAdmin && (
                    <div className="flex justify-end">
                      <PrimaryButton disabled={busy} onClick={() => run(() => apiP.saveAccounts(g.accounts.map((a) => ({
                        id: a.id, is_selected: selected[a.id] ?? a.is_selected, ...(a.currency === "MAD" ? {} : { fx_rate_to_mad: Number(fx[a.id] ?? a.fx_rate_to_mad) || 1 }),
                      }))))}>Enregistrer les comptes suivis</PrimaryButton>
                    </div>
                  )}
                </>
              )}
              <p className="text-xs text-[#5F6672]">Les campagnes {cfg.name} apparaissent dans Campagnes et le tableau de bord (synchro automatique toutes les 15 min). Pause, activation et budget se font ici avec la même confirmation que Meta. Pour l’instant, créez les nouvelles campagnes dans {cfg.footer} (en pause) : elles arrivent ici à la synchro.</p>
            </>
          )}
        </div>
      )}
    </Card>
  );
}

export function AdsConnectionsPage() {
  const { isAdmin, canManage, canView } = useAdsRole();
  const conn = useLoader("connection", () => getConnection());
  const logs = useLoader("logs", () => (canView ? getLogs() : Promise.resolve([])));
  const [override, setOverride] = useState<ConnectionStatus | null>(null);
  const [busy, setBusy] = useState(false);
  const s = override ?? conn.data;

  async function run(fn: () => Promise<ConnectionStatus>) {
    setBusy(true);
    try { setOverride(await fn()); logs.reload(); } catch (e) { modal.error(errorText(e)); } finally { setBusy(false); }
  }

  async function login() {
    setBusy(true);
    try { window.location.href = (await getAuthUrl()).url; } catch (e) { modal.error(errorText(e)); setBusy(false); }
  }

  if (!canView) return <AdsShell title="Connexions"><ErrorNote message="Accès réservé à l’administrateur, au media buyer et au manager." /></AdsShell>;

  return (
    <AdsShell title="Connexions" subtitle="Comptes Meta, Google Ads et TikTok Ads reliés via les API officielles. Les tokens restent chiffrés côté serveur.">
      <ErrorNote message={conn.error} />
      {!s ? <Skeleton className="h-96 rounded-2xl" /> : (
        <>
          <Card title={<span className="flex items-center gap-2"><PlatformLogo platform="meta" size={22} />Meta Business</span>}
            action={s.connected && <div className="flex flex-wrap gap-2">
              {canManage && <GhostButton disabled={busy} onClick={() => run(refreshConnection)}>Actualiser les actifs</GhostButton>}
              {isAdmin && <GhostButton disabled={busy} onClick={() => modal.confirm({ message: "Déconnecter Meta Ads ? Les statistiques déjà synchronisées sont conservées.", confirmLabel: "Déconnecter", cancelLabel: "Annuler", onConfirm: () => run(disconnect) })}>Déconnecter</GhostButton>}
            </div>}>
            {!s.configured && <p className="mb-3 rounded-xl bg-[#FDECEA] px-3 py-2 text-sm text-[#B3261E]">L’application Meta n’est pas configurée sur le serveur (META_SOCIAL_APP_ID / META_SOCIAL_APP_SECRET).</p>}
            {!s.connected || !s.connection ? (
              <div className="flex flex-col gap-3 text-sm">
                <p>Aucun compte publicitaire connecté. Connectez le Business Portfolio Khadmatona Group pour importer comptes, Pages, Instagram, numéros WhatsApp et pixels.</p>
                {isAdmin ? (
                  <div className="flex flex-wrap gap-2">
                    <PrimaryButton disabled={busy || !s.configured} onClick={login}>Se connecter avec Facebook</PrimaryButton>
                    <GhostButton disabled={busy} onClick={() => adsModal({ title: "Token utilisateur système", content: <TokenForm onDone={(r) => { setOverride(r); logs.reload(); }} /> })}>Utiliser un token système</GhostButton>
                  </div>
                ) : <p className="text-[#5F6672]">Seul l’administrateur peut connecter le compte.</p>}
              </div>
            ) : (
              <div className="grid gap-4 md:grid-cols-2">
                <dl className="grid grid-cols-[150px_1fr] gap-y-1.5 text-sm">
                  <dt className="text-[#5F6672]">Statut</dt>
                  <dd>{s.connection.status === "connected" ? <Pill tone="green">Connecté</Pill> : s.connection.status === "needs_reconnect" ? <Pill tone="yellow">Reconnexion requise</Pill> : <Pill tone="red">Erreur</Pill>}</dd>
                  <dt className="text-[#5F6672]">Business Portfolio</dt><dd>{s.connection.business_name ?? s.connection.business_id ?? "—"}</dd>
                  <dt className="text-[#5F6672]">Type de token</dt><dd>{s.connection.token_type === "system" ? "Utilisateur système (sans expiration)" : "Utilisateur"}</dd>
                  <dt className="text-[#5F6672]">Expiration</dt><dd>{s.connection.token_expires_at ? dateTime(s.connection.token_expires_at) : "—"}</dd>
                  <dt className="text-[#5F6672]">Connecté le</dt><dd>{dateTime(s.connection.connected_at)}</dd>
                  <dt className="text-[#5F6672]">Dernière synchro</dt><dd>{dateTime(s.connection.last_synced_at)}</dd>
                  {s.connection.last_error && <><dt className="text-[#5F6672]">Dernière erreur</dt><dd className="text-[#B3261E]">{s.connection.last_error}</dd></>}
                </dl>
                <div>
                  <p className="mb-2 text-sm font-semibold">Autorisations</p>
                  <ul className="grid gap-1 text-sm">
                    {s.permissions.map((p) => (
                      <li key={p.name} className="flex items-center gap-2">
                        {p.granted ? <CheckCircle2 className="h-4 w-4 text-[#2E6B3F]" /> : <XCircle className="h-4 w-4 text-[#B3261E]" />}
                        <code className="text-xs">{p.name}</code>
                        <span className="text-xs text-[#5F6672]">{PERMISSION_HELP[p.name] ?? ""}</span>
                      </li>
                    ))}
                  </ul>
                  {s.permissions.some((p) => !p.granted) && isAdmin && <GhostButton className="mt-3" disabled={busy} onClick={login}>Accorder les autorisations manquantes</GhostButton>}
                </div>
              </div>
            )}
          </Card>

          {s.connected && (
            <>
              <Card title="Comptes publicitaires">
                {s.accounts.length === 0 ? <p className="text-sm text-[#5F6672]">Aucun compte publicitaire accessible avec ce token.</p> : (
                  <Sheet minWidth={820}>
                    <thead><tr><th>Compte</th><th>ID</th><th>Devise</th><th>Fuseau</th><th>Statut</th><th>Plafond</th><th>Dépensé (total)</th><th>Suivi</th><th>Dernière synchro</th></tr></thead>
                    <tbody>
                      {s.accounts.map((a) => (
                        <tr key={a.id}>
                          <td className="font-semibold">{a.name}</td><td className="font-mono text-xs">{a.external_id}</td><td>{a.currency}</td><td>{a.timezone ?? "—"}</td>
                          <td>{a.active ? <Pill tone="green">Actif</Pill> : <Pill tone="red">Désactivé ({a.account_status ?? "?"})</Pill>}</td>
                          <td>{a.spend_cap_cents ? money(a.spend_cap_cents, a.currency) : "Aucun"}</td>
                          <td>{money(a.amount_spent_cents, a.currency)}</td>
                          <td>{a.is_selected ? <Pill tone="yellow">Suivi</Pill> : "—"}</td>
                          <td>{dateTime(a.last_synced_at)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </Sheet>
                )}
              </Card>
              <Card title="Actifs liés">
                {s.assets.length === 0 ? <p className="text-sm text-[#5F6672]">Aucun actif trouvé.</p> : (
                  <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    {s.assets.map((a) => (
                      <div key={`${a.type}-${a.external_id}`} className="flex items-center gap-3 rounded-xl border border-[#E6E8EC] p-3">
                        <PlatformLogo platform={ASSET_LOGO[a.type]} size={28} />
                        <div className="min-w-0 text-sm"><p className="truncate font-semibold">{a.name}</p><p className="text-xs text-[#5F6672]">{ASSET_LABEL[a.type]} · {a.external_id}</p></div>
                      </div>
                    ))}
                  </div>
                )}
              </Card>
              {isAdmin && s.connection && <Card title="Paramètres"><SettingsForm key={JSON.stringify(s.connection.settings)} status={s} onSaved={setOverride} /></Card>}
            </>
          )}

          <PlatformCard platform="google" onChanged={logs.reload} />
          <PlatformCard platform="tiktok" onChanged={logs.reload} />

          <Card title="Autres plateformes">
            <div className="flex flex-wrap gap-2">
              {s.platforms.filter((p) => p.key !== "google" && p.key !== "tiktok").map((p) => (
                <span key={p.key} className="flex items-center gap-2 rounded-full border border-[#E6E8EC] bg-white px-3 py-1.5 text-sm">
                  {p.name} {p.available ? <Pill tone="green">Disponible</Pill> : <Pill tone="gray">Bientôt</Pill>}
                </span>
              ))}
            </div>
            <p className="mt-2 text-xs text-[#5F6672]">Messenger et Instagram Direct n’ont pas encore de boîte de réception dans le CRM : leurs conversations sont comptées par Meta mais ne créent pas de prospect automatiquement.</p>
          </Card>

          <Card title="Historique des actions">
            {!logs.data ? <Skeleton className="h-32" /> : logs.data.length === 0 ? <p className="text-sm text-[#5F6672]">Aucune action enregistrée.</p> : (
              <Sheet minWidth={700}>
                <thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Détail</th></tr></thead>
                <tbody>{logs.data.slice(0, 50).map((l) => <tr key={l.id}><td>{dateTime(l.created_at)}</td><td>{l.user ?? "Système"}</td><td>{l.action}</td><td className="max-w-[420px] truncate">{l.summary}</td></tr>)}</tbody>
              </Sheet>
            )}
          </Card>
        </>
      )}
    </AdsShell>
  );
}

/** Facebook Login redirect target: exchanges the code server-side. */
export function AdsConnectionCallbackPage() {
  const params = useSearchParams();
  const router = useRouter();
  const [failure, setFailure] = useState("");
  const done = useRef(false);
  const code = params.get("code");
  const state = params.get("state");
  const immediate = params.get("error") ? params.get("error_description") ?? "Connexion annulée." : !code || !state ? "Réponse Facebook incomplète." : "";
  const error = immediate || failure;
  useEffect(() => {
    if (done.current || !code || !state || immediate) return;
    done.current = true;
    completeAuth(code, state).then(() => router.replace("/dashboard/ads/connections")).catch((e: unknown) => setFailure(errorText(e)));
  }, [code, state, immediate, router]);
  return (
    <AdsShell title="Connexion Meta">
      <Card>{error ? <ErrorNote message={error} /> : <p className="text-sm">Connexion en cours…</p>}</Card>
    </AdsShell>
  );
}

/** Google / TikTok login redirect target: exchanges the code server-side. */
export function AdsPlatformCallbackPage({ platform }: { platform: AdPlatform }) {
  const params = useSearchParams();
  const router = useRouter();
  const [failure, setFailure] = useState("");
  const done = useRef(false);
  const name = PLATFORM_CARD[platform].name;
  // TikTok sends auth_code (and code); Google sends code.
  const code = params.get("auth_code") ?? params.get("code");
  const state = params.get("state");
  const immediate = params.get("error") ? (params.get("error") === "access_denied" ? `Connexion ${name} annulée.` : params.get("error") ?? "") : !code || !state ? `Réponse ${name} incomplète.` : "";
  const error = immediate || failure;
  useEffect(() => {
    if (done.current || !code || !state || immediate) return;
    done.current = true;
    platformApi(platform).complete(code, state).then(() => router.replace("/dashboard/ads/connections")).catch((e: unknown) => setFailure(errorText(e)));
  }, [code, state, immediate, router, platform]);
  return (
    <AdsShell title={`Connexion ${name}`}>
      <Card>{error ? <ErrorNote message={error} /> : <p className="text-sm">Connexion en cours…</p>}</Card>
    </AdsShell>
  );
}
