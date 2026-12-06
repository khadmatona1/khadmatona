"use client";

import { useMemo, useState } from "react";
import clsx from "clsx";
import { getCreatives, getOptions } from "@/lib/ads";
import { Skeleton } from "@/components/ui/skeleton";
import type { CreativeRow } from "@/types/ads";
import {
  AdsShell, Card, ErrorNote, FilterBar, GhostButton, Pill, Sheet, SourceTag, dateOnly, exportExcel, exportPdf, money, num, pct, ratio, useAdsFilters, useAdsRole,
  useLoader, type ExportColumn,
} from "./ads-ui";

type SortKey = "commercial_score" | "qualified" | "cost_per_qualified_cents" | "cost_per_message_cents" | "converted" | "roas" | "spend_mad_cents";

const SORTS: [SortKey, string][] = [
  ["commercial_score", "Score commercial"], ["qualified", "Leads qualifiés"], ["cost_per_qualified_cents", "Coût par lead qualifié"],
  ["converted", "Contrats signés"], ["roas", "ROAS"], ["cost_per_message_cents", "Coût par message"], ["spend_mad_cents", "Dépense"],
];

const ASCENDING: SortKey[] = ["cost_per_qualified_cents", "cost_per_message_cents"];

function sortRows(rows: CreativeRow[], key: SortKey) {
  const asc = ASCENDING.includes(key);
  return [...rows].sort((a, b) => {
    const av = a[key], bv = b[key];
    if (av === null && bv === null) return 0;
    if (av === null) return 1;
    if (bv === null) return -1;
    return asc ? (av as number) - (bv as number) : (bv as number) - (av as number);
  });
}

function Thumb({ row, size = 56 }: { row: CreativeRow; size?: number }) {
  return (
    <div className="shrink-0 overflow-hidden rounded-lg bg-[#EEF0F3]" style={{ width: size, height: size }}>
      {/* eslint-disable-next-line @next/next/no-img-element -- Meta CDN thumbnail */}
      {row.thumbnail_url ? <img src={row.thumbnail_url} alt="" className="h-full w-full object-cover" /> : <div className="grid h-full place-items-center text-[0.65rem] text-[#9AA0AA]">{row.type}</div>}
    </div>
  );
}

const COLUMNS: ExportColumn<CreativeRow>[] = [
  { header: "Publicité", value: (r) => r.name, width: 32 },
  { header: "Campagne", value: (r) => r.campaign ?? "", width: 26 },
  { header: "Dépense (DH)", value: (r) => r.spend_mad_cents / 100 },
  { header: "Conversations", value: (r) => r.conversations },
  { header: "Prospects", value: (r) => r.prospects },
  { header: "Qualifiés", value: (r) => r.qualified },
  { header: "RDV", value: (r) => r.appointments },
  { header: "Visites", value: (r) => r.visits },
  { header: "Contrats", value: (r) => r.converted },
  { header: "Coût / message (DH)", value: (r) => (r.cost_per_message_cents === null ? "" : r.cost_per_message_cents / 100) },
  { header: "Coût / qualifié (DH)", value: (r) => (r.cost_per_qualified_cents === null ? "" : r.cost_per_qualified_cents / 100) },
  { header: "ROAS", value: (r) => r.roas ?? "" },
  { header: "Score", value: (r) => r.commercial_score ?? "" },
  { header: "Fiable", value: (r) => (r.reliable ? "Oui" : "Volume insuffisant") },
];

export function AdsCreativesPage() {
  const { canView } = useAdsRole();
  const state = useAdsFilters("30d");
  const options = useLoader("options", () => getOptions());
  const data = useLoader(state.key, () => getCreatives(state.filters));
  const [sort, setSort] = useState<SortKey>("commercial_score");
  const [compare, setCompare] = useState<string[]>([]);
  const rows = useMemo(() => sortRows(data.data ?? [], sort), [data.data, sort]);
  const reliable = rows.filter((r) => r.reliable);
  const best = sortRows(reliable, "commercial_score")[0];
  const compared = rows.filter((r) => compare.includes(r.key));

  if (!canView) return <AdsShell title="Creative Performance"><ErrorNote message="Accès réservé à l’administrateur, au media buyer et au manager." /></AdsShell>;

  const toggle = (key: string) => setCompare((c) => (c.includes(key) ? c.filter((k) => k !== key) : c.length >= 3 ? [...c.slice(1), key] : [...c, key]));

  return (
    <AdsShell title="Creative Performance" subtitle="Chaque visuel jugé sur les résultats commerciaux, pas seulement sur le coût par message."
      action={rows.length > 0 && <div className="flex gap-2">
        <GhostButton onClick={() => exportExcel("creatives-khadmatona-group", "Créas", COLUMNS, rows)}>Export Excel</GhostButton>
        <GhostButton onClick={() => exportPdf("Creative Performance", `${state.filters.from} → ${state.filters.to}`, COLUMNS, rows)}>Export PDF</GhostButton>
      </div>}>
      <FilterBar state={state} options={options.data} show={["account", "platform", "user", "service"]} />
      <ErrorNote message={data.error} />
      <p className="rounded-xl bg-[#FFF8DB] px-4 py-2 text-sm text-[#5C4300]">
        Règle de classement : le score commercial combine taux de qualification, rendez-vous, visites, contrats et coût par lead qualifié. Une créa n’est classée qu’à partir de 30 prospects attribués ; en dessous, elle est marquée « volume insuffisant ».
      </p>

      {!data.data ? <Skeleton className="h-96 rounded-2xl" /> : rows.length === 0 ? (
        <Card><p className="text-sm text-[#5F6672]">Aucune publicité avec des statistiques sur la période. Lancez une synchronisation depuis le tableau de bord.</p></Card>
      ) : (
        <>
          <div className="grid gap-4 lg:grid-cols-3">
            <Card title="Meilleure créa (données fiables)" className="lg:col-span-1">
              {best ? (
                <div className="flex gap-3">
                  <Thumb row={best} size={84} />
                  <div className="min-w-0 text-sm">
                    <p className="truncate font-semibold">{best.name}</p>
                    <p className="text-xs text-[#5F6672]">{best.campaign}</p>
                    <p className="mt-2">{num(best.qualified)} qualifiés · {money(best.cost_per_qualified_cents)} / qualifié</p>
                    <p>{num(best.converted)} contrats · ROAS {ratio(best.roas)}</p>
                  </div>
                </div>
              ) : <p className="text-sm text-[#5F6672]">Pas encore assez de volume pour désigner une gagnante (30 prospects minimum par créa).</p>}
            </Card>
            <Card title="Comparer côte à côte" className="lg:col-span-2" action={compare.length > 0 && <GhostButton onClick={() => setCompare([])}>Vider</GhostButton>}>
              {compared.length < 2 ? <p className="text-sm text-[#5F6672]">Cochez 2 ou 3 publicités dans le tableau pour les comparer.</p> : (
                <div className={clsx("grid gap-3", compared.length === 3 ? "sm:grid-cols-3" : "sm:grid-cols-2")}>
                  {compared.map((r) => (
                    <div key={r.key} className="rounded-xl border border-[#E6E8EC] p-3 text-sm dark:border-border">
                      <div className="mb-2 flex gap-2"><Thumb row={r} size={48} /><p className="line-clamp-2 font-semibold">{r.name}</p></div>
                      <dl className="grid grid-cols-2 gap-y-1 text-xs">
                        <dt className="text-[#5F6672]">Dépense</dt><dd className="text-end tabular-nums">{money(r.spend_mad_cents)}</dd>
                        <dt className="text-[#5F6672]">Coût / message</dt><dd className="text-end tabular-nums">{money(r.cost_per_message_cents)}</dd>
                        <dt className="text-[#5F6672]">Taux qualif.</dt><dd className="text-end tabular-nums">{pct(r.qualification_rate)}</dd>
                        <dt className="text-[#5F6672]">Coût / qualifié</dt><dd className="text-end tabular-nums">{money(r.cost_per_qualified_cents)}</dd>
                        <dt className="text-[#5F6672]">RDV · visites</dt><dd className="text-end tabular-nums">{r.appointments} · {r.visits}</dd>
                        <dt className="text-[#5F6672]">Contrats</dt><dd className="text-end tabular-nums">{r.converted}</dd>
                        <dt className="text-[#5F6672]">ROAS</dt><dd className="text-end tabular-nums">{ratio(r.roas)}</dd>
                        <dt className="text-[#5F6672]">Score</dt><dd className="text-end font-semibold tabular-nums">{r.reliable ? num(r.commercial_score) : "—"}</dd>
                      </dl>
                    </div>
                  ))}
                </div>
              )}
            </Card>
          </div>

          <Card title={<span className="flex flex-wrap items-center gap-2">Toutes les publicités <SourceTag source="meta" /><SourceTag source="crm" /></span>}
            action={<label className="flex items-center gap-2 text-sm">Trier par
              <select value={sort} onChange={(e) => setSort(e.target.value as SortKey)} className="min-h-9 rounded-lg border border-[#DADDE3] bg-white px-2 text-sm dark:bg-surface">
                {SORTS.map(([k, l]) => <option key={k} value={k}>{l}</option>)}
              </select>
            </label>}>
            <Sheet minWidth={1250}>
              <thead>
                <tr>
                  <th aria-label="Comparer" />
                  <th>Publicité</th><th>Statut</th><th>Lancée</th><th>Dépense</th><th>Conv.</th><th>Coût/msg</th><th>Prospects</th><th>Qualifiés</th><th>Non qualifiés</th>
                  <th>Taux qualif.</th><th>Coût/qualifié</th><th>RDV</th><th>Visites</th><th>Contrats</th><th>CA</th><th>ROAS</th><th>Score</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((r) => (
                  <tr key={r.key}>
                    <td><input type="checkbox" aria-label={`Comparer ${r.name}`} checked={compare.includes(r.key)} onChange={() => toggle(r.key)} className="h-4 w-4" /></td>
                    <td>
                      <div className="flex max-w-[280px] items-center gap-2">
                        <Thumb row={r} size={40} />
                        <div className="min-w-0"><p className="truncate font-semibold">{r.name}</p><p className="truncate text-xs text-[#5F6672]">{r.campaign}</p></div>
                      </div>
                    </td>
                    <td>{r.status === "ACTIVE" ? <Pill tone="green">Active</Pill> : <Pill tone="gray">En pause</Pill>}</td>
                    <td>{dateOnly(r.launched_at)}</td>
                    <td className="text-end tabular-nums">{money(r.spend_mad_cents)}</td>
                    <td className="text-end tabular-nums">{num(r.conversations)}</td>
                    <td className="text-end tabular-nums">{money(r.cost_per_message_cents)}</td>
                    <td className="text-end tabular-nums">{num(r.prospects)}</td>
                    <td className="text-end tabular-nums">{num(r.qualified)}</td>
                    <td className="text-end tabular-nums">{num(r.disqualified)}</td>
                    <td className="text-end tabular-nums">{pct(r.qualification_rate)}</td>
                    <td className="text-end tabular-nums">{money(r.cost_per_qualified_cents)}</td>
                    <td className="text-end tabular-nums">{num(r.appointments)}</td>
                    <td className="text-end tabular-nums">{num(r.visits)}</td>
                    <td className="text-end tabular-nums">{num(r.converted)}</td>
                    <td className="text-end tabular-nums">{money(r.revenue_cents)}</td>
                    <td className="text-end tabular-nums">{ratio(r.roas)}</td>
                    <td className="text-end">{r.reliable ? <b className="tabular-nums">{num(r.commercial_score)}</b> : <Pill tone="yellow">Volume insuffisant</Pill>}</td>
                  </tr>
                ))}
              </tbody>
            </Sheet>
          </Card>
        </>
      )}
    </AdsShell>
  );
}
