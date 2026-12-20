"use client";

import { useEffect, useState } from "react";
import QRCode from "qrcode";
import { ShieldCheck } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Field } from "@/components/ui/field";
import { ApiError, api } from "@/lib/api";

type Setup = { secret: string; otpauth_url: string };

/** Turn the authenticator-app second factor on / off for the signed-in account. */
export function TwoFactorCard() {
  const [enabled, setEnabled] = useState<boolean | null>(null);
  const [setup, setSetup] = useState<(Setup & { qr: string }) | null>(null);
  const [recovery, setRecovery] = useState<string[] | null>(null);
  const [code, setCode] = useState("");
  const [password, setPassword] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let active = true;
    api.get<{ enabled: boolean }>("/api/v1/auth/two-factor")
      .then((r) => { if (active) setEnabled(r.enabled); })
      .catch(() => { if (active) setEnabled(false); });
    return () => { active = false; };
  }, []);

  async function act(run: () => Promise<void>) {
    setBusy(true);
    setError("");
    try {
      await run();
    } catch (caught) {
      setError(caught instanceof ApiError ? (caught.fieldError("code") ?? caught.fieldError("password") ?? caught.message) : "Erreur, réessayez.");
    } finally {
      setBusy(false);
    }
  }

  const start = () => act(async () => {
    const data = await api.post<Setup>("/api/v1/auth/two-factor");
    setSetup({ ...data, qr: await QRCode.toDataURL(data.otpauth_url, { margin: 1, width: 220 }) });
  });
  const confirm = () => act(async () => {
    const data = await api.post<{ recovery_codes: string[] }>("/api/v1/auth/two-factor/confirm", { code });
    setRecovery(data.recovery_codes);
    setSetup(null);
    setEnabled(true);
    setCode("");
  });
  const disable = () => act(async () => {
    await api.post("/api/v1/auth/two-factor/disable", { password });
    setEnabled(false);
    setPassword("");
    setRecovery(null);
  });

  return (
    <Card className="w-full max-w-xl">
      <p className="mb-1 flex items-center gap-2 font-semibold text-text">
        <ShieldCheck className="h-5 w-5 text-gold-primary" />
        Double authentification
        {enabled && <span className="rounded-full bg-success-surface px-2 py-0.5 text-xs text-success">Activée</span>}
      </p>
      <p className="mb-4 text-sm text-text-muted">
        En plus du mot de passe, un code à 6 chiffres de votre téléphone (Google Authenticator, Microsoft Authenticator...) est demandé à la connexion.
      </p>
      {error && <p role="alert" className="mb-3 text-sm text-error">{error}</p>}

      {recovery && (
        <div className="mb-4 rounded-lg border border-gold-primary/40 bg-gold-primary/10 p-3 text-sm">
          <p className="font-semibold text-text">Codes de secours (à garder en lieu sûr, chacun ne sert qu&apos;une fois) :</p>
          <p className="mt-2 grid grid-cols-2 gap-1 font-mono text-xs">{recovery.map((c) => <span key={c}>{c}</span>)}</p>
        </div>
      )}

      {enabled === null ? null : enabled ? (
        <div className="flex flex-wrap items-end gap-3">
          <Field label="Mot de passe pour désactiver" type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} />
          <Button type="button" variant="secondary" isLoading={busy} disabled={!password} onClick={disable}>Désactiver</Button>
        </div>
      ) : setup ? (
        <div className="flex flex-col gap-3">
          <p className="text-sm text-text">1. Scannez ce QR code avec l&apos;application (ou saisissez la clé).</p>
          {/* eslint-disable-next-line @next/next/no-img-element -- local data: URL */}
          <img src={setup.qr} alt="QR code de double authentification" width={220} height={220} className="rounded-lg bg-white p-2" />
          <p className="font-mono text-xs break-all text-text-muted">{setup.secret}</p>
          <p className="text-sm text-text">2. Entrez le code affiché par l&apos;application.</p>
          <div className="flex flex-wrap items-end gap-3">
            <Field label="Code" inputMode="numeric" autoComplete="one-time-code" placeholder="123456" value={code} onChange={(e) => setCode(e.target.value)} />
            <Button type="button" isLoading={busy} disabled={code.replace(/\D/g, "").length !== 6} onClick={confirm}>Activer</Button>
          </div>
        </div>
      ) : (
        <Button type="button" isLoading={busy} onClick={start}>Activer la double authentification</Button>
      )}
    </Card>
  );
}
