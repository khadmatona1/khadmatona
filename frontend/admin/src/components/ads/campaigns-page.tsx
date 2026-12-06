"use client";

import Link from "next/link";
import { useState } from "react";
import { Copy, RefreshCw } from "lucide-react";
import {
  decideRequest, duplicateAd, duplicateCampaign, getCampaign, getCampaigns, getFinance, getLogs, getOptions, getRequests, setAdStatus, setAllocation,
  setCampaignBudget, setCampaignStatus, syncNow,
} from "@/lib/ads";
import { modal } from "@/lib/modal";
import { Skeleton } from "@/components/ui/skeleton";
import type { AdsOptions, CampaignRow, ChangeRequest } from "@/types/ads";
import {
  ALLOCATION_LABELS, AdsShell, Card, ErrorNote, FilterBar, GhostButton, OBJECTIVE_LABELS, Pill, PrimaryButton, SERVICE_LABELS, Sheet, dateTime,
  deliveryPill, inputClass, money, num, ratio, useAdsFilters, useAdsRole, useLoader,
} from "./ads-ui";

const budgetOf = (c: { daily_budget_cents: number | null; lifetime_budget_cents: number | null }) => c.daily_budget_cents ?? c.lifetime_budget_cents ?? 0;

function errorText(e: unknown) {
  return e instanceof Error ? e.message : "Action impossible";
}

/** Explicit budget confirmation before anything starts spending (spec §4/§12). */
function ConfirmSpend({ title, intro, amountCents, currency, days, onConfirm }: { title: string; intro: string; amountCents: number; currency: string; days: number | null; onConfirm: () => Promise<void> }) {
  const [checked, setChecked] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  return (
    <div className="flex flex-col gap-3 text-sm">
      <p className="font-semibold">{title}</p>
      <p className="text-[#3A404B] dark:text-text-muted">{intro}</p>
      <div className="rounded-xl bg-[#FFF8DB] p-3 text-[#1A1D23]">
        Budget : <b>{money(amountCents, currency)}</b>{days ? <> · dépense maximale estimée sur {days} jours : <b>{money(amountCents * days, currency)}</b></> : null}
      </div>
      <label className="flex items-start gap-2"><input type="checkbox" checked={checked} onChange={(e) => setChecked(e.target.checked)} className="mt-0.5 h-4 w-4" />Je confirme ce budget et j’autorise la dépense.</label>
      <ErrorNote message={error} />
      <div className="flex justify-end gap-2">
        <GhostButton onClick={() => modal.close()}>Annuler</GhostButton>
        <PrimaryButton disabled={!checked || busy} onClick={async () => { setBusy(true); setError(""); try { await onConfirm(); modal.close(); } catch (e) { setError(errorText(e)); } finally { setBusy(false); } }}>Confirmer</PrimaryButton>
      </div>
      <p className="text-xs text-[#5F6672]">Action enregistrée dans l’historique.</p>
    </div>
  );
}

function BudgetForm({ campaign, isAdmin, onDone }: { campaign: CampaignRow; isAdmin: boolean; onDone: () => void }) {
  const current = budgetOf(campaign);
  const [value, setValue] = useState(String(current / 100));
  const [step, setStep] = useState<"edit" | "confirm">("edit");
  const [error, setError] = useState("");
  const cents = Math.round(Number(value) * 100);
  const increase = cents > current;
  async function save(confirm?: number) {
    const r = await setCampaignBudget(campaign.id, cents, confirm);
    if (r.request) modal.success("Hausse de budget envoyée à l’administrateur pour validation.");
    onDone();
  }
  if (step === "confirm") {
    return <ConfirmSpend title={`Nouveau budget pour « ${campaign.name} »`} intro={`Budget actuel : ${money(current, campaign.currency ?? "MAD")}.`} amountCents={cents} currency={campaign.currency ?? "MAD"} days={campaign.daily_budget_cents ? 30 : null} onConfirm={() => save(cents)} />;
  }
  return (
    <div className="flex flex-col gap-3 text-sm">
      <label className="flex flex-col gap-1 font-semibold">{campaign.daily_budget_cents ? "Budget journalier" : "Budget global"} ({campaign.currency === "MAD" ? "DH" : campaign.currency})
        <input type="number" min={1} step="1" value={value} onChange={(e) => setValue(e.target.value)} className={inputClass} />
      </label>
      {increase && !isAdmin && <p className="rounded-lg bg-[#FFF4CC] p-2 text-[#7A5900]">Une hausse doit être validée par l’administrateur : une demande lui sera envoyée.</p>}
      <ErrorNote message={error} />
      <div className="flex justify-end gap-2">
        <GhostButton onClick={() => modal.close()}>Annuler</GhostButton>
        <PrimaryButton disabled={!cents || cents === current} onClick={async () => {
          if (increase && isAdmin) { setStep("confirm"); return; }
          try { await save(); modal.close(); } catch (e) { setError(errorText(e)); }
        }}>{increase && !isAdmin ? "Demander la hausse" : "Enregistrer"}</PrimaryButton>
      </div>
    </div>
  );
}

function AllocationForm({ campaign, options, onDone }: { campaign: CampaignRow; options: AdsOptions | null; onDone: () => void }) {
  const [allocation, setA] = useState<string>(campaign.allocation);
  const [propertyId, setP] = useState<string>(campaign.property_id ? String(campaign.property_id) : "");
  const [service, setS] = useState<string>(campaign.service ?? "");
  const [error, setError] = useState("");
  return (
    <div className="flex flex-col gap-3 text-sm">
      <label className="flex flex-col gap-1 font-semibold">Affecter la dépense à
        <select value={allocation} onChange={(e) => setA(e.target.value)} className={inputClass}>{Object.entries(ALLOCATION_LABELS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
      </label>
      {(allocation === "property" || allocation === "owner") && (
        <label className="flex flex-col gap-1 font-semibold">Appartement
          <select value={propertyId} onChange={(e) => setP(e.target.value)} className={inputClass}><option value="">Choisir…</option>{options?.properties.map((p) => <option key={p.id} value={p.id}>{p.title}</option>)}</select>
        </label>
      )}
      <label className="flex flex-col gap-1 font-semibold">Service immobilier
        <select value={service} onChange={(e) => setS(e.target.value)} className={inputClass}><option value="">Non défini</option>{Object.entries(SERVICE_LABELS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
      </label>
      <p className="text-xs text-[#5F6672]">Affectation analytique uniquement : la comptabilité retient les factures Meta saisies dans Finance.</p>
      <ErrorNote message={error} />
      <div className="flex justify-end gap-2">
        <GhostButton onClick={() => modal.close()}>Annuler</GhostButton>
        <PrimaryButton onClick={async () => { try { await setAllocation(campaign.id, { allocation, property_id: propertyId ? Number(propertyId) : null, service: service || null }); onDone(); modal.close(); } catch (e) { setError(errorText(e)); } }}>Enregistrer</PrimaryButton>
      </div>
    </div>
  );
}

function CampaignDetail({ campaign, canManage, isAdmin, onChange }: { campaign: CampaignRow; canManage: boolean; isAdmin: boolean; onChange: () => void }) {
  const detail = useLoader(`c${campaign.id}`, () => getCampaign(campaign.id));
  const logs = useLoader(`l${campaign.id}`, () => getLogs(campaign.id));
  return (
    <div className="flex flex-col gap-4 text-sm">
      <div className="flex flex-wrap gap-2">{deliveryPill(campaign.status, campaign.effective_status)}{campaign.special_ad_categories.includes("HOUSING") && <Pill tone="yellow">Catégorie spéciale Logement</Pill>}<Pill tone="gray">{campaign.account}</Pill></div>
      <p className="font-semibold">Publicités</p>
      {!detail.data ? <Skeleton className="h-20 w-full" /> : detail.data.ads.length === 0 ? <p className="text-[#5F6672]">Aucune publicité synchronisée.</p> : (
        <ul className="flex flex-col gap-2">
          {detail.data.ads.map((ad) => (
            <li key={ad.id} className="flex flex-wrap items-start gap-3 rounded-xl border border-[#E6E8EC] p-3 dark:border-border">
              {/* eslint-disable-next-line @next/next/no-img-element -- Meta CDN thumbnail */}
              {ad.thumbnail_url ? <img src={ad.thumbnail_url} alt="" className="h-14 w-14 rounded-lg object-cover" /> : <span className="h-14 w-14 rounded-lg bg-[#EEF0F3]" aria-hidden="true" />}
              <div className="min-w-0 flex-1">
                <p className="font-semibold">{ad.name} {deliveryPill(ad.status, ad.effective_status)}</p>
                {ad.body && <p className="line-clamp-2 text-[#5F6672]">{ad.body}</p>}
                {ad.rejection_reasons.length > 0 && <p className="mt-1 text-[#B3261E]">Motif de rejet : {ad.rejection_reasons.join(" · ")}</p>}
              </div>
              {canManage && (
                <div className="flex gap-1.5">
                  {ad.status === "ACTIVE"
                    ? <GhostButton className="min-h-8 px-2.5 text-xs" onClick={async () => { try { await setAdStatus(ad.id, "PAUSED"); detail.reload(); onChange(); } catch (e) { modal.error(errorText(e)); } }}>Pause</GhostButton>
                    : isAdmin && <GhostButton className="min-h-8 px-2.5 text-xs" onClick={async () => { try { await setAdStatus(ad.id, "ACTIVE"); detail.reload(); onChange(); } catch (e) { modal.error(errorText(e)); } }}>Activer</GhostButton>}
                  <GhostButton className="min-h-8 px-2.5 text-xs" onClick={async () => { try { await duplicateAd(ad.id); detail.reload(); modal.success("Publicité dupliquée en pause."); } catch (e) { modal.error(errorText(e)); } }}><Copy className="h-3.5 w-3.5" />Dupliquer</GhostButton>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      <p className="font-semibold">Historique</p>
      <ul className="flex flex-col gap-1 text-[#3A404B] dark:text-text-muted">
        {(logs.data ?? []).slice(0, 15).map((l) => <li key={l.id}>{dateTime(l.created_at)} · {l.user ?? "Système"} · {l.summary}</li>)}
        {logs.data?.length === 0 && <li>Aucune action enregistrée.</li>}
      </ul>
    </div>
  );
}

export function AdsCampaignsPage() {
  const { canManage, isAdmin, canView } = useAdsRole();
  const state = useAdsFilters("30d");
  const options = useLoader("options", () => getOptions());
  const rows = useLoader(state.key, () => getCampaigns(state.filters));
  const requests = useLoader("requests", () => getRequests());
  const finance = useLoader(`fin${state.key}`, () => getFinance(state.filters));
  const [syncing, setSyncing] = useState(false);
  const reload = () => { rows.reload(); requests.reload(); finance.reload(); };

  function toggle(c: CampaignRow) {
    if (c.status === "ACTIVE") {
      void setCampaignStatus(c.id, "PAUSED").then(reload).catch((e) => modal.error(errorText(e)));
      return;
    }
    if (!isAdmin) {
      void setCampaignStatus(c.id, "ACTIVE").then(() => { modal.success("Demande d’activation envoyée à l’administrateur."); reload(); }).catch((e) => modal.error(errorText(e)));
      return;
    }
    const budget = budgetOf(c);
    modal.custom({ title: "Activer la campagne", content: <ConfirmSpend title={`Activer « ${c.name} » ?`} intro="La campagne est en pause. Une fois activée, Meta commencera à dépenser le budget."
      amountCents={budget} currency={c.currency ?? "MAD"} days={c.daily_budget_cents ? 30 : null}
      onConfirm={async () => { await setCampaignStatus(c.id, "ACTIVE", budget); reload(); }} /> });
  }

  function decide(r: ChangeRequest, approve: boolean) {
    if (!approve) { void decideRequest(r.id, false).then(reload).catch((e) => modal.error(errorText(e))); return; }
    const amount = r.type === "budget" ? Number(r.payload?.to_cents ?? 0) : budgetOf(r.campaign ?? { daily_budget_cents: null, lifetime_budget_cents: null });
    modal.custom({ title: "Valider la demande", content: <ConfirmSpend title={r.type === "activate" ? `Activer « ${r.campaign?.name} »` : `Hausse de budget « ${r.campaign?.name} »`}
      intro={`Demandé par ${r.requested_by_name ?? "un media buyer"}.`} amountCents={amount} currency="MAD" days={null}
      onConfirm={async () => { await decideRequest(r.id, true, amount); reload(); }} /> });
  }

  if (!canView) return <AdsShell title="Campagnes"><ErrorNote message="Accès réservé à l’administrateur, au media buyer et au manager." /></AdsShell>;
  const pending = (requests.data ?? []).filter((r) => r.status === "pending");

  return (
    <AdsShell title="Campagnes" subtitle="Synchronisées avec Meta dans les deux sens. Toute nouvelle campagne est créée en pause."
      action={<div className="flex flex-wrap gap-2">
        {canManage && <GhostButton disabled={syncing} onClick={async () => { setSyncing(true); try { await syncNow(); reload(); } catch (e) { modal.error(errorText(e)); } finally { setSyncing(false); } }}><RefreshCw className={syncing ? "h-4 w-4 animate-spin" : "h-4 w-4"} />Synchroniser</GhostButton>}
        {canManage && <Link href="/dashboard/ads/campaigns/new" className="inline-flex min-h-10 items-center rounded-xl bg-[#FFC629] px-4 text-sm font-semibold text-[#1A1D23]">+ Créer</Link>}
      </div>}>
      <FilterBar state={state} options={options.data} campaigns={[]} show={["account", "service"]} />
      <ErrorNote message={rows.error} />
      {pending.length > 0 && (
        <Card title={`Demandes en attente de validation (${pending.length})`}>
          <ul className="flex flex-col gap-2 text-sm">
            {pending.map((r) => (
              <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#F0D27A] bg-[#FFF8DB] px-3 py-2">
                <span>{r.type === "activate" ? "Activation" : `Budget ${money(r.payload?.from_cents)} → ${money(r.payload?.to_cents)}`} · <b>{r.campaign?.name}</b> · par {r.requested_by_name}</span>
                {isAdmin && <span className="flex gap-2"><GhostButton className="min-h-8" onClick={() => decide(r, false)}>Refuser</GhostButton><PrimaryButton className="min-h-8" onClick={() => decide(r, true)}>Valider</PrimaryButton></span>}
              </li>
            ))}
          </ul>
        </Card>
      )}
      {!rows.data ? <Skeleton className="h-72 w-full" /> : rows.data.length === 0 ? <Card><p className="text-sm text-[#5F6672]">Aucune campagne. Connectez Meta puis synchronisez, ou créez une campagne.</p></Card> : (
        <Sheet minWidth={1350}>
          <thead><tr>
            <th>Diffusion</th><th>Campagne</th><th>Statut</th><th>Objectif</th><th>Budget</th><th>Dépensé</th>
            <th className="!bg-[#EEF4FF]">Conversations (Meta)</th><th className="!bg-[#FFF8DB]">Prospects (CRM)</th><th className="!bg-[#FFF8DB]">Qualifiés</th>
            <th className="!bg-[#FFF8DB]">Coût / qualifié</th><th className="!bg-[#FFF8DB]">ROAS</th><th>Affectation Finance</th><th>Actions</th>
          </tr></thead>
          <tbody>
            {rows.data.map((c) => {
              const on = c.status === "ACTIVE";
              const rejected = c.effective_status === "DISAPPROVED" || c.effective_status === "WITH_ISSUES";
              return (
                <tr key={c.id}>
                  <td>
                    <button type="button" role="switch" aria-checked={on} aria-label={`${on ? "Mettre en pause" : "Activer"} ${c.name}`} disabled={!canManage || rejected} onClick={() => toggle(c)}
                      className="flex h-6 w-11 items-center rounded-full p-0.5 transition-colors disabled:opacity-40" style={{ background: on ? "#0866FF" : "#C9CDD4", justifyContent: on ? "flex-end" : "flex-start" }}>
                      <span className="h-5 w-5 rounded-full bg-white shadow" />
                    </button>
                  </td>
                  <td className="max-w-[260px]">
                    <button type="button" className="truncate text-start font-semibold hover:underline" onClick={() => modal.custom({ title: c.name, content: <CampaignDetail campaign={c} canManage={canManage} isAdmin={isAdmin} onChange={reload} /> })}>{c.name}</button>
                    <div className="text-[0.7rem] text-[#5F6672]">{c.special_ad_categories.includes("HOUSING") ? "Logement · " : ""}{c.service ? SERVICE_LABELS[c.service] : "Service non défini"}{c.pending_requests.length ? " · demande en attente" : ""}</div>
                  </td>
                  <td>{deliveryPill(c.status, c.effective_status)}</td>
                  <td>{OBJECTIVE_LABELS[c.objective ?? ""] ?? c.objective ?? "—"}</td>
                  <td>{c.daily_budget_cents ? `${money(c.daily_budget_cents, c.currency ?? "MAD")}/j` : c.lifetime_budget_cents ? `${money(c.lifetime_budget_cents, c.currency ?? "MAD")} global` : "Par ensemble"}</td>
                  <td>{money(c.spend_mad_cents)}</td>
                  <td>{num(c.conversations)}</td><td>{num(c.prospects)}</td><td>{num(c.qualified)}</td><td>{money(c.cost_per_qualified_cents)}</td><td className="font-semibold">{ratio(c.roas)}</td>
                  <td>{canManage ? <button type="button" className="hover:underline" onClick={() => modal.custom({ title: "Affectation Finance", content: <AllocationForm campaign={c} options={options.data} onDone={reload} /> })}>{ALLOCATION_LABELS[c.allocation]}</button> : ALLOCATION_LABELS[c.allocation]}</td>
                  <td>
                    {canManage ? (
                      <span className="flex gap-2 text-[#8A6400]">
                        <button type="button" className="hover:underline" disabled={!budgetOf(c)} onClick={() => modal.custom({ title: "Modifier le budget", content: <BudgetForm campaign={c} isAdmin={isAdmin} onDone={reload} /> })}>Budget</button>
                        <button type="button" className="hover:underline" onClick={() => modal.confirm({ message: `Dupliquer « ${c.name} » (la copie sera en pause) ?`, confirmLabel: "Dupliquer", cancelLabel: "Annuler", onConfirm: async () => { try { await duplicateCampaign(c.id); reload(); modal.success("Campagne dupliquée en pause."); } catch (e) { modal.error(errorText(e)); } } })}>Dupliquer</button>
                      </span>
                    ) : "—"}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </Sheet>
      )}

      <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <Card title="Rapprochement avec Finance">
          {!finance.data ? <Skeleton className="h-32 w-full" /> : (
            <div className="flex flex-col gap-3 text-sm">
              <Sheet minWidth={460}>
                <thead><tr><th>Mois</th><th>Dépense Meta (DH)</th><th>Factures dans Finance</th><th>Écart</th></tr></thead>
                <tbody>{finance.data.months.map((m) => (
                  <tr key={m.month}><td>{m.month}</td><td>{money(m.meta_spend_mad_cents)}</td><td>{money(m.finance_invoices_cents)}</td>
                    <td>{m.difference_cents === 0 ? <Pill tone="green">Rapproché</Pill> : <span className={m.difference_cents > 0 ? "text-[#B3261E]" : "text-[#5F6672]"}>{money(m.difference_cents)}</span>}</td></tr>
                ))}</tbody>
              </Sheet>
              <p className="text-xs text-[#5F6672]">{finance.data.rule}</p>
            </div>
          )}
        </Card>
        <Card title="Rentabilité publicitaire par service et par appartement">
          {!finance.data ? <Skeleton className="h-32 w-full" /> : (
            <Sheet minWidth={460}>
              <thead><tr><th>Affectation</th><th>Dépense</th><th>CA attribué</th><th>ROAS</th></tr></thead>
              <tbody>
                {Object.entries(finance.data.services).map(([k, v]) => <tr key={k}><td>{SERVICE_LABELS[k] ?? "Service non défini"}</td><td>{money(v.spend_mad_cents)}</td><td>{money(v.revenue_cents)}</td><td>{ratio(v.spend_mad_cents ? v.revenue_cents / v.spend_mad_cents : null)}</td></tr>)}
                {finance.data.properties.map((p) => <tr key={p.property_id}><td>{p.title}{p.rebilled_to_owner ? " (refacturé)" : ""}</td><td>{money(p.spend_mad_cents)}</td><td>{money(p.revenue_cents)}</td><td>{ratio(p.spend_mad_cents ? p.revenue_cents / p.spend_mad_cents : null)}</td></tr>)}
              </tbody>
            </Sheet>
          )}
        </Card>
      </div>
    </AdsShell>
  );
}
