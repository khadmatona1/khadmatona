"use client";

import { Fragment, useEffect, useState } from "react";
import { STATUS_LABELS, verifyContract, type PublicVerification } from "@/lib/contracts/api";

export function ContractVerification({ code }: { code: string }) {
  const [result, setResult] = useState<PublicVerification | null>(null);
  const [missing, setMissing] = useState(false);

  useEffect(() => {
    verifyContract(code).then(setResult).catch(() => setMissing(true));
  }, [code]);

  const fmt = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString("fr-FR", { timeZone: "Africa/Casablanca" }) : "—");

  return (
    <div className="ads-light flex min-h-[70vh] items-center justify-center bg-[#F2F4F1] px-5 py-12 text-[#101412]">
      <div className="w-full max-w-md rounded-2xl border border-[#DCE2DC] bg-white p-6">
        <div className="text-sm font-bold tracking-[0.12em]">KHADMATONA <span className="text-[#B58125]">GROUP</span></div>
        {missing && (
          <div className="mt-5 rounded-xl bg-[#FBE3E0] p-4 text-[#8E2219]">
            <div className="text-lg font-bold">Document inconnu</div>
            <p className="mt-1 text-sm">Ce code ne correspond à aucun contrat émis par KHADMATONA. Le document n’est peut-être pas authentique.</p>
          </div>
        )}
        {!missing && !result && <p className="mt-5 text-[#4F5A53]">Vérification…</p>}
        {result && (
          <div className="mt-5 flex flex-col gap-3">
            <div className="rounded-xl bg-[#DDF1E4] p-4 text-[#145A36]">
              <div className="text-lg font-bold">Document authentique ✓</div>
              <p className="mt-1 text-sm">Émis par {result.agency}.</p>
            </div>
            <dl className="grid grid-cols-[120px_1fr] gap-y-2 text-sm">
              <dt className="text-[#4F5A53]">Référence</dt><dd className="font-semibold">{result.reference}</dd>
              <dt className="text-[#4F5A53]">Document</dt><dd>{result.template_name}</dd>
              <dt className="text-[#4F5A53]">Créé le</dt><dd>{fmt(result.created_at)}</dd>
              <dt className="text-[#4F5A53]">Statut</dt><dd>{STATUS_LABELS[result.status]}{result.signed_at ? ` le ${fmt(result.signed_at)}${result.signed_via === "online" ? " (en ligne)" : ""}` : ""}</dd>
              {result.parties.map((p) => (<Fragment key={p.label}><dt className="text-[#4F5A53]">{p.label}</dt><dd>{p.name ?? "—"}</dd></Fragment>))}
            </dl>
          </div>
        )}
      </div>
    </div>
  );
}
