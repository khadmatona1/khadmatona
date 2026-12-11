"use client";

import { useEffect, useRef, useState, type PointerEvent as ReactPointerEvent } from "react";
import { ContractSheet } from "@/components/contracts/contract-sheet";
import { ApiError } from "@/lib/api";
import { getSigning, submitSigning, type PublicSigning } from "@/lib/contracts/api";
import { compressImage } from "@/lib/contracts/compress-image";
import { templateById } from "@/lib/contracts/render";
import type { ContractLanguage } from "@/lib/contracts/templates";

const SKY = "#0EA5E9";
const SKY_DARK = "#082F49";

/** Shrinks the 640px A4 sheet to the phone's width. */
function FittedSheet(props: Parameters<typeof ContractSheet>[0]) {
  const box = useRef<HTMLDivElement>(null);
  const [zoom, setZoom] = useState(1);
  useEffect(() => {
    const el = box.current;
    if (!el) return;
    const update = () => setZoom(Math.min(1, el.clientWidth / 640));
    update();
    const observer = new ResizeObserver(update);
    observer.observe(el);
    return () => observer.disconnect();
  }, []);
  return (
    <div ref={box} className="w-full overflow-hidden rounded-xl border border-[#DCE2DC]">
      <div style={{ zoom }}>
        <ContractSheet {...props} />
      </div>
    </div>
  );
}

export function ContractSigningPage({ token }: { token: string }) {
  const [contract, setContract] = useState<PublicSigning | null>(null);
  const [failure, setFailure] = useState("");
  const [step, setStep] = useState(0);
  const [language, setLanguage] = useState<ContractLanguage>("fr");
  const [front, setFront] = useState<File | null>(null);
  const [back, setBack] = useState<File | null>(null);
  const [accepted, setAccepted] = useState(false);
  const [hasSignature, setHasSignature] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const drawing = useRef(false);

  useEffect(() => {
    getSigning(token)
      .then((c) => { setContract(c); setLanguage(c.language); if (c.signer.signed_at) setStep(3); })
      .catch((e) => setFailure(e instanceof ApiError && e.status === 410 ? e.message : "Ce lien n’est pas valide. Demandez un nouveau lien à votre conseiller."));
  }, [token]);

  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas || step !== 2) return;
    const resize = () => {
      const ratio = Math.max(window.devicePixelRatio || 1, 1);
      const rect = canvas.getBoundingClientRect();
      canvas.width = rect.width * ratio;
      canvas.height = rect.height * ratio;
      const ctx = canvas.getContext("2d");
      ctx?.setTransform(ratio, 0, 0, ratio, 0, 0);
      if (ctx) { ctx.lineWidth = 2.4; ctx.lineCap = "round"; ctx.lineJoin = "round"; ctx.strokeStyle = "#0F1714"; }
      setHasSignature(false);
    };
    resize();
    window.addEventListener("resize", resize);
    return () => window.removeEventListener("resize", resize);
  }, [step]);

  const point = (e: ReactPointerEvent<HTMLCanvasElement>) => {
    const rect = e.currentTarget.getBoundingClientRect();
    return { x: e.clientX - rect.left, y: e.clientY - rect.top };
  };

  async function sign() {
    if (!contract || !front || !hasSignature || !accepted || !canvasRef.current) return;
    const signature = canvasRef.current.toDataURL("image/png");
    setBusy(true); setError("");
    try {
      const form = new FormData();
      form.set("signature", signature);
      form.set("identity_front", await compressImage(front));
      if (back) form.set("identity_back", await compressImage(back));
      form.set("accept_terms", "1");
      setContract(await submitSigning(token, form));
      setStep(3);
    } catch (e) {
      const fieldError = e instanceof ApiError && e.status === 422 ? Object.values(e.errors)[0]?.[0] : undefined;
      setError(fieldError ?? "L’envoi n’a pas abouti (connexion lente ou photo trop lourde). Vérifiez votre connexion et réessayez. · ما توصلناش بالتوقيع، تأكد من الأنترنت وعاود المحاولة.");
    } finally {
      setBusy(false);
    }
  }

  if (failure) return <div className="mx-auto max-w-md px-5 py-16 text-center text-[#8E2219]">{failure}</div>;
  if (!contract) return <div className="mx-auto max-w-md px-5 py-16 text-center text-[#4F5A53]">Chargement du contrat…</div>;

  const template = templateById(contract.template);
  const signerName = contract.signer.name ?? "";
  const signatures = Object.fromEntries(contract.signatures.map((s) => [s.slot, { image: s.signature, signedAt: s.signed_at }]));
  const sheet = <FittedSheet templateId={contract.template} values={contract.data} language={language} settings={contract.settings} reference={contract.reference} verificationCode={contract.verification_code} signatures={signatures} />;
  const steps = ["Lire le contrat", "Photo de la CIN", "Signer", "Terminé"];

  return (
    <div className="ads-light min-h-screen bg-[#F2F4F1] text-[#101412]">
      <div className="bg-[#0F1714] px-5 pb-4 pt-5 text-white">
        <div className="mx-auto flex max-w-2xl flex-col gap-2.5">
          <div className="flex items-center justify-between">
            <span className="text-sm font-bold tracking-[0.12em]">KHADMATONA <span className="text-[#E2B84D]">GROUP</span></span>
            <span className="text-xs text-[#A9B8AE]">Signature sécurisée</span>
          </div>
          <div className="grid grid-cols-4 gap-1.5">
            {steps.map((_, i) => <span key={i} className="h-1 rounded" style={{ background: i < step || step === 3 ? "#3FB37A" : i === step ? SKY : "#3A4740" }} />)}
          </div>
          <div className="text-xs text-[#A9B8AE]">{step < 3 ? `Étape ${step + 1}/3 · ${steps[step]}` : "Terminé"}</div>
        </div>
      </div>

      <div className="mx-auto flex max-w-2xl flex-col gap-4 px-5 py-5">
        {step === 0 && (
          <>
            <div dir="rtl" className="text-lg font-bold">السلام عليكم {signerName.split(" ")[0]}</div>
            <p className="text-[15px] leading-relaxed">Bonjour {signerName.split(" ")[0]}, voici votre <strong>{template.name.toLowerCase()}</strong> ({contract.reference}). Lisez-le, puis signez depuis votre téléphone.</p>
            <div className="flex gap-1 self-start rounded-full bg-[#E3E8E3] p-1">
              {([["fr", "Français"], ["ar", "العربية"], ["bi", "Les deux"]] as const).map(([v, l]) => (
                <button key={v} type="button" onClick={() => setLanguage(v)} className={`h-9 rounded-full px-3.5 text-sm ${language === v ? "bg-[#0F1714] font-semibold text-white" : ""}`}>{l}</button>
              ))}
            </div>
            {sheet}
            <button type="button" onClick={() => setStep(1)} className="h-[52px] rounded-2xl text-base font-bold" style={{ background: SKY, color: SKY_DARK }}>J’ai lu le contrat · Continuer</button>
          </>
        )}
        {step === 1 && (
          <>
            <h1 className="text-lg font-bold">Photo de votre CIN</h1>
            <p className="text-sm leading-relaxed text-[#3A453F]">Recto obligatoire, verso conseillé. Elle sert à confirmer que c’est bien vous qui signez. صورة البطاقة الوطنية</p>
            <div className="grid grid-cols-2 gap-2.5">
              {[["Recto", front, setFront], ["Verso", back, setBack]].map(([label, file, setter]) => (
                <label key={label as string} className="flex h-32 cursor-pointer flex-col items-center justify-center gap-1 rounded-2xl border-2 border-dashed text-center text-[13.5px] font-semibold" style={file ? { background: "#DDF1E4", borderColor: "#3FB37A", color: "#145A36" } : { background: "#fff", borderColor: "#9AA79F" }}>
                  {label as string}{file ? " ✓" : ""}
                  <span className="text-xs font-normal">{file ? (file as File).name.slice(0, 22) : "toucher pour prendre la photo"}</span>
                  <input type="file" accept="image/*,application/pdf" capture="environment" className="sr-only" onChange={(e) => (setter as (f: File | null) => void)(e.target.files?.[0] ?? null)} />
                </label>
              ))}
            </div>
            <div className="flex gap-2">
              <button type="button" onClick={() => setStep(0)} className="h-[52px] flex-1 rounded-2xl border border-[#CBD3CC] bg-white font-semibold">Retour</button>
              <button type="button" disabled={!front} onClick={() => setStep(2)} className="h-[52px] flex-[2] rounded-2xl font-bold disabled:opacity-50" style={{ background: SKY, color: SKY_DARK }}>Continuer</button>
            </div>
          </>
        )}
        {step === 2 && (
          <>
            <h1 className="text-lg font-bold">Votre signature</h1>
            <p className="text-sm text-[#3A453F]">Signez avec le doigt dans le cadre. وقع بصبعك داخل الإطار</p>
            <div className="overflow-hidden rounded-2xl border-2 border-dashed border-[#9AA79F] bg-white">
              <canvas
                ref={canvasRef}
                className="h-52 w-full touch-none"
                aria-label="Zone de signature"
                onPointerDown={(e) => { drawing.current = true; e.currentTarget.setPointerCapture(e.pointerId); const p = point(e); const ctx = e.currentTarget.getContext("2d"); ctx?.beginPath(); ctx?.moveTo(p.x, p.y); }}
                onPointerMove={(e) => { if (!drawing.current) return; const p = point(e); const ctx = e.currentTarget.getContext("2d"); ctx?.lineTo(p.x, p.y); ctx?.stroke(); setHasSignature(true); }}
                onPointerUp={() => { drawing.current = false; }}
                onPointerCancel={() => { drawing.current = false; }}
              />
              <div className="flex justify-end border-t border-[#E6EAE5] bg-[#F8FAF8] p-1.5">
                <button type="button" className="rounded-lg px-3 py-1.5 text-sm font-semibold" onClick={() => { const c = canvasRef.current; c?.getContext("2d")?.clearRect(0, 0, c.width, c.height); setHasSignature(false); }}>Effacer</button>
              </div>
            </div>
            <label className="flex items-start gap-2.5 text-[13.5px] leading-snug">
              <input type="checkbox" checked={accepted} onChange={(e) => setAccepted(e.target.checked)} className="mt-0.5 h-5 w-5 accent-[#0EA5E9]" />
              <span>J’ai lu le contrat {contract.reference} et je l’accepte. · قرأت العقد وأوافق عليه.</span>
            </label>
            {error && <p className="text-sm text-[#8E2219]">{error}</p>}
            <div className="flex gap-2">
              <button type="button" onClick={() => setStep(1)} className="h-[52px] flex-1 rounded-2xl border border-[#CBD3CC] bg-white font-semibold">Retour</button>
              <button type="button" disabled={!hasSignature || !accepted || busy} onClick={sign} className="h-[52px] flex-[2] rounded-2xl font-bold disabled:opacity-50" style={{ background: SKY, color: SKY_DARK }}>{busy ? "Envoi…" : "Signer le contrat"}</button>
            </div>
          </>
        )}
        {step === 3 && (
          <>
            <div className="flex flex-col items-center gap-3 py-4 text-center">
              <div className="flex h-20 w-20 items-center justify-center rounded-full" style={{ background: SKY }}>
                <svg width="40" height="40" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke={SKY_DARK} strokeWidth="2.6" strokeLinecap="round" strokeLinejoin="round" /></svg>
              </div>
              <h1 className="text-[22px] font-bold">Contrat signé</h1>
              <div dir="rtl" className="text-[17px]">تم توقيع العقد بنجاح</div>
              <p className="text-sm leading-relaxed text-[#3A453F]">
                Merci. Votre signature est enregistrée{contract.signer.signed_at ? ` le ${new Date(contract.signer.signed_at).toLocaleString("fr-FR", { timeZone: "Africa/Casablanca" })}` : ""}. Votre conseiller KHADMATONA a reçu le contrat. Vous pouvez l’enregistrer en PDF ci-dessous.
              </p>
              <button type="button" onClick={() => window.print()} className="h-12 rounded-2xl bg-[#0F1714] px-6 font-bold text-white">Enregistrer en PDF</button>
            </div>
            <div className="contract-print">{sheet}</div>
          </>
        )}
      </div>
    </div>
  );
}
