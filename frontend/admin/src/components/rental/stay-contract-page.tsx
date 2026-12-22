"use client";

import { useEffect, useRef, useState, type FormEvent, type PointerEvent as ReactPointerEvent, type ReactNode } from "react";
import { useLocale } from "next-intl";
import { CalendarDays, CheckCircle2, Clock3, LockKeyhole, Plus, ShieldCheck, Trash2, Upload, UsersRound } from "lucide-react";
import { displayDay, displayMoney, stayContractLabels, type StayContractLabels } from "@/components/rental/stay-contract-copy";
import { StayContractDocument, StayContractTerms } from "@/components/rental/stay-contract-document";
import { ApiError } from "@/lib/api";
import { compressImage } from "@/lib/contracts/compress-image";
import { getStayContract, signStayContract } from "@/lib/stay-contract";
import type { StayContractData } from "@/types/stay-contract";

type Errors = Record<string, string>;

export function StayContractPage({ token, initialContract }: { token: string; initialContract?: StayContractData }) {
  const locale = useLocale();
  const t = stayContractLabels(locale);
  const rtl = locale === "ar";
  const [contract, setContract] = useState<StayContractData | null>(initialContract ?? null);
  const [loading, setLoading] = useState(!initialContract);
  const [failure, setFailure] = useState("");

  useEffect(() => {
    if (initialContract) return;
    getStayContract(token)
      .then(setContract)
      // 410: the server says why (stay cancelled or finished).
      .catch((error) => setFailure(error instanceof ApiError && error.status === 410 ? error.message : t.loadError))
      .finally(() => setLoading(false));
  }, [initialContract, token, t.loadError]);

  if (loading) return <div className="mx-auto max-w-5xl px-4 py-20"><div className="skeleton h-80 rounded-2xl" /></div>;
  if (!contract) return <div className="mx-auto max-w-3xl px-4 py-20"><div className="rounded-2xl border border-error/30 bg-error-surface p-8 text-center text-error">{failure}</div></div>;
  if (contract.status === "signed") {
    return (
      <div className="bg-surface-muted py-10" dir={rtl ? "rtl" : "ltr"}>
        <div className="mx-auto max-w-4xl space-y-6 px-4">
          <div className="flex flex-col items-center gap-3 text-center">
            <CheckCircle2 size={52} className="text-success" />
            <h1 className="font-display text-2xl font-semibold text-text sm:text-3xl">{contract.kind === "registration" ? t.signedRegistration : t.signedTitle}</h1>
            <p className="text-sm text-text-muted">{t.signedIntro}</p>
            <button type="button" onClick={() => window.print()} className="rounded-xl bg-gradient-gold px-6 py-3 font-bold text-ink">{t.print}</button>
          </div>
          <StayContractDocument contract={contract} labels={t} rtl={rtl} />
        </div>
      </div>
    );
  }
  return <SigningForm token={token} contract={contract} labels={t} rtl={rtl} onSigned={(signed) => { setContract(signed); window.scrollTo({ top: 0 }); }} />;
}

function SigningForm({ token, contract, labels: t, rtl, onSigned }: { token: string; contract: StayContractData; labels: StayContractLabels; rtl: boolean; onSigned: (contract: StayContractData) => void }) {
  const registration = contract.kind === "registration";
  const asksIdentity = contract.asks_identity;
  const asksCopy = asksIdentity && !registration;
  const others = Math.max(0, contract.stay.guests_count - 1);
  const [children, setChildren] = useState(0);
  // Stable ids, so removing one adult keeps what was typed for the next.
  const [adults, setAdults] = useState(() => Array.from({ length: others }, (_, index) => index));
  const nextAdult = useRef(others);
  const [front, setFront] = useState<File | null>(null);
  const [back, setBack] = useState<File | null>(null);
  const [documentType, setDocumentType] = useState("cin");
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState("");
  const [errors, setErrors] = useState<Errors>({});
  const canvasRef = useRef<HTMLCanvasElement>(null);
  const formRef = useRef<HTMLFormElement>(null);
  const [hasSignature, setHasSignature] = useState(false);

  useEffect(() => {
    if (Object.keys(errors).length) formRef.current?.querySelector("[data-error]")?.scrollIntoView({ behavior: "smooth", block: "center" });
  }, [errors]);

  function changeChildren(count: number) {
    setChildren(count);
    setAdults((list) => list.slice(0, Math.max(0, others - count)));
  }

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (asksCopy && !front) { setErrors({ identity_document: t.documentRequired }); return; }
    if (!hasSignature || !canvasRef.current) { setErrors({ signature: t.signatureRequired }); return; }
    const form = new FormData(event.currentTarget);
    setBusy(true); setFailure(""); setErrors({});
    try {
      form.set("signature", canvasRef.current.toDataURL("image/png"));
      if (front && asksCopy) form.set("identity_document", await compressImage(front));
      if (back && asksCopy && documentType !== "passport") form.set("identity_document_back", await compressImage(back));
      onSigned(await signStayContract(token, form));
    } catch (error) {
      const api = error instanceof ApiError ? error : null;
      if (api) setErrors(Object.fromEntries(Object.entries(api.errors).map(([key, values]) => [key, values[0]])));
      setFailure(api?.status === 422 ? t.submitError : api?.status === 429 ? t.tooMany : api?.status === 410 ? api.message : t.networkError);
    } finally { setBusy(false); }
  }

  let section = 0;

  return (
    <div className="bg-surface-muted py-8" dir={rtl ? "rtl" : "ltr"}>
      <div className="mx-auto max-w-4xl px-4">
        <header className="rounded-2xl border border-border bg-surface p-5 shadow-md sm:p-8">
          <span className="flex items-center gap-2 text-sm font-semibold text-gold-primary"><LockKeyhole size={15} />{t.eyebrow}</span>
          <h1 className="mt-2 font-display text-2xl font-semibold text-text sm:text-4xl">{registration ? t.registrationTitle : t.title}</h1>
          <p className="mt-3 max-w-2xl text-text-muted">{registration ? t.registrationIntro : t.intro}</p>
        </header>

        <form ref={formRef} onSubmit={submit} className="mt-5 space-y-5" aria-busy={busy}>
          <Section number={++section} title={t.stay}>
            <div className="grid grid-cols-2 gap-4">
              <div className="col-span-2"><ReadOnly label={t.property} value={contract.stay.property_title} /></div>
              <ReadOnly label={t.checkIn} value={displayDay(contract.stay.check_in_date)} icon={<CalendarDays size={16} />} />
              <ReadOnly label={t.checkOut} value={displayDay(contract.stay.check_out_date)} icon={<CalendarDays size={16} />} />
              <ReadOnly label={t.guests} value={String(contract.stay.guests_count)} icon={<UsersRound size={16} />} />
              {contract.stay.total_amount !== null && <ReadOnly label={t.total} value={displayMoney(contract.stay.total_amount)} />}
              {contract.guest.phone && <ReadOnly label={t.phone} value={contract.guest.phone} />}
              {contract.guest.email && <ReadOnly label={t.email} value={contract.guest.email} />}
              <div className="col-span-2 sm:col-span-1"><Input label={`${t.arrival} (${t.optional})`} name="estimated_arrival_time" type="time" icon={<Clock3 size={16} />} error={errors.estimated_arrival_time} /></div>
            </div>
          </Section>

          <Section number={++section} title={t.client}>
            <PersonFields labels={t} errors={errors} asksIdentity={asksIdentity} name={contract.guest.name} onDocumentType={setDocumentType}>
              <Input label={`${t.birthPlace} (${t.optional})`} name="birth_place" error={errors.birth_place} />
              <div className="sm:col-span-2"><Input label={t.address} name="address" autoComplete="street-address" maxLength={255} required error={errors.address} /></div>
            </PersonFields>
            {asksCopy && (
              <div className="mt-4 grid gap-4 sm:grid-cols-2">
                <FilePicker label={`${t.document} *`} help={t.documentHelp} change={t.change} file={front} onChange={setFront} error={errors.identity_document} />
                {documentType !== "passport" && <FilePicker label={`${t.documentBack} (${t.optional})`} help={t.documentHelp} change={t.change} file={back} onChange={setBack} error={errors.identity_document_back} />}
              </div>
            )}
          </Section>

          {others === 0 ? <input type="hidden" name="children_count" value="0" /> : (
            <Section number={++section} title={t.others}>
              <p className="-mt-3 mb-4 text-sm text-text-muted">{t.othersHint}</p>
              <SelectInput label={t.children} name="children_count" value={String(children)} onChange={(value) => changeChildren(Number(value))} error={errors.children_count}>
                {Array.from({ length: others + 1 }, (_, count) => <option key={count} value={count}>{count}</option>)}
              </SelectInput>
              {errors.occupants && <p data-error className="mt-2 text-sm text-error">{errors.occupants}</p>}
              {adults.map((id, index) => (
                <fieldset key={id} className="mt-5 min-w-0 rounded-xl border border-border p-4">
                  <div className="mb-3 flex items-center justify-between">
                    <strong className="text-text">{t.adult} {index + 2}</strong>
                    <button type="button" onClick={() => setAdults((list) => list.filter((item) => item !== id))} className="flex items-center gap-1.5 text-sm text-text-muted hover:text-error"><Trash2 size={15} />{t.remove}</button>
                  </div>
                  <PersonFields labels={t} errors={errors} asksIdentity={asksIdentity} prefix={`occupants[${index}]`} errorPrefix={`occupants.${index}.`} />
                </fieldset>
              ))}
              {adults.length + children < others && (
                <button type="button" onClick={() => setAdults((list) => [...list, nextAdult.current++])} className="mt-4 flex items-center gap-2 text-sm font-semibold text-gold-primary"><Plus size={16} />{t.addAdult}</button>
              )}
            </Section>
          )}

          {contract.terms.length > 0 && (
            <Section number={++section} title={t.rules}>
              <StayContractTerms terms={contract.terms} className="text-sm leading-relaxed text-text" />
            </Section>
          )}

          <Section number={++section} title={t.sign}>
            <div className="rounded-xl bg-surface-muted p-4 text-xs leading-relaxed text-text-muted">
              <p className="mb-1 flex items-center gap-2 font-semibold text-text"><ShieldCheck size={16} className="text-gold-primary" />{t.privacyTitle}</p>
              {contract.privacy}
            </div>
            <Consent name="accept_privacy" text={t.acceptPrivacy} error={errors.accept_privacy} />
            <Consent name="accept_terms" text={registration ? t.acceptRegistration : t.accept} error={errors.accept_terms} />
            <SignaturePad canvasRef={canvasRef} clearLabel={t.clear} label={t.sign} onChange={setHasSignature} />
            <p className="mt-2 text-xs text-text-muted">{t.signHelp}</p>
            {errors.signature && <p data-error className="mt-1 text-sm text-error">{errors.signature}</p>}
          </Section>

          {failure && <p role="alert" className="rounded-xl bg-error-surface p-4 text-sm text-error">{failure}</p>}
          <button disabled={busy} className="w-full rounded-xl bg-gradient-gold px-6 py-4 text-base font-bold text-ink shadow-gold disabled:opacity-50">{busy ? t.sending : registration ? t.submitRegistration : t.submit}</button>
        </form>
      </div>
    </div>
  );
}

/** The identity the lodging form asks of every adult. The ID itself is only asked once the CNDP authorised it. */
function PersonFields({ labels: t, errors, asksIdentity, name, prefix, errorPrefix = "", onDocumentType, children }: { labels: StayContractLabels; errors: Errors; asksIdentity: boolean; name?: string; prefix?: string; errorPrefix?: string; onDocumentType?: (type: string) => void; children?: ReactNode }) {
  const field = (key: string) => ({ name: prefix ? `${prefix}[${key}]` : key, error: errors[errorPrefix + key], required: true });
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      <div className="sm:col-span-2"><Input label={t.name} defaultValue={name} maxLength={255} {...field("full_name")} /></div>
      <SelectInput label={t.sex} defaultValue="" {...field("sex")}>
        <option value="" disabled />
        <option value="F">{t.female}</option>
        <option value="M">{t.male}</option>
      </SelectInput>
      <Input label={t.birth} type="date" {...field("birth_date")} />
      <Input label={t.nationality} maxLength={100} {...field("nationality")} />
      <Input label={t.residence} maxLength={100} {...field("residence_country")} />
      {asksIdentity && (
        <>
          <SelectInput label={t.documentType} defaultValue="cin" onChange={onDocumentType} {...field("document_type")}>
            {(["cin", "passport", "residence_permit"] as const).map((type) => <option key={type} value={type}>{t[type]}</option>)}
          </SelectInput>
          <Input label={t.identity} maxLength={100} {...field("identity_number")} />
        </>
      )}
      {children}
    </div>
  );
}

function SignaturePad({ canvasRef, clearLabel, label, onChange }: { canvasRef: React.RefObject<HTMLCanvasElement | null>; clearLabel: string; label: string; onChange: (hasSignature: boolean) => void }) {
  const drawing = useRef(false);

  useEffect(() => {
    const canvas = canvasRef.current;
    if (!canvas) return;
    let width = 0;
    const resize = () => {
      const rect = canvas.getBoundingClientRect();
      // Phones fire "resize" when the keyboard or address bar moves: only a new width needs a new canvas.
      if (rect.width === width) return;
      width = rect.width;
      const ratio = Math.max(window.devicePixelRatio || 1, 1);
      canvas.width = rect.width * ratio;
      canvas.height = rect.height * ratio;
      const context = canvas.getContext("2d");
      if (context) { context.setTransform(ratio, 0, 0, ratio, 0, 0); context.lineWidth = 2.4; context.lineCap = "round"; context.lineJoin = "round"; context.strokeStyle = "#0F1714"; }
      onChange(false);
    };
    resize();
    window.addEventListener("resize", resize);
    return () => window.removeEventListener("resize", resize);
  }, [canvasRef, onChange]);

  const point = (event: ReactPointerEvent<HTMLCanvasElement>) => {
    const rect = event.currentTarget.getBoundingClientRect();
    return [event.clientX - rect.left, event.clientY - rect.top] as const;
  };
  const stop = () => { drawing.current = false; };

  return (
    <div className="mt-4 overflow-hidden rounded-xl border border-border-strong bg-white">
      <canvas
        ref={canvasRef}
        aria-label={label}
        className="h-48 w-full touch-none"
        onPointerDown={(event) => { drawing.current = true; event.currentTarget.setPointerCapture(event.pointerId); const context = event.currentTarget.getContext("2d"); context?.beginPath(); context?.moveTo(...point(event)); }}
        onPointerMove={(event) => { if (!drawing.current) return; const context = event.currentTarget.getContext("2d"); context?.lineTo(...point(event)); context?.stroke(); onChange(true); }}
        onPointerUp={stop}
        onPointerCancel={stop}
      />
      <div className="flex justify-end border-t border-border bg-surface-muted p-2">
        <button type="button" onClick={() => { const canvas = canvasRef.current; canvas?.getContext("2d")?.clearRect(0, 0, canvas.width, canvas.height); onChange(false); }} className="rounded-lg px-4 py-2 text-sm font-semibold text-text hover:bg-surface">{clearLabel}</button>
      </div>
    </div>
  );
}

function FilePicker({ label, help, change, file, onChange, error }: { label: string; help: string; change: string; file: File | null; onChange: (file: File | null) => void; error?: string }) {
  return (
    <div className="min-w-0">
      <p className="text-sm font-semibold text-text">{label}</p>
      <label className={`mt-2 flex min-h-28 cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border border-dashed px-4 py-5 text-center text-sm focus-within:border-gold-primary ${file ? "border-success bg-success-surface text-success" : "border-border-strong bg-surface-muted text-text-muted hover:border-gold-primary"}`}>
        {file ? <CheckCircle2 size={22} /> : <Upload size={22} className="text-gold-primary" />}
        <span className={file ? "max-w-full truncate" : ""}>{file ? file.name : help}</span>
        {file && <span className="text-xs underline">{change}</span>}
        <input className="sr-only" type="file" accept="image/*,application/pdf" onChange={(event) => { if (event.target.files?.[0]) onChange(event.target.files[0]); }} />
      </label>
      {error && <p data-error className="mt-1 text-xs text-error">{error}</p>}
    </div>
  );
}

function Consent({ name, text, error }: { name: string; text: string; error?: string }) {
  return (
    <>
      <label className="mt-4 flex items-start gap-3 text-sm text-text"><input type="checkbox" name={name} value="1" required className="mt-0.5 h-5 w-5 shrink-0 accent-[var(--color-gold-primary)]" />{text}</label>
      {error && <p data-error className="mt-1 text-xs text-error">{error}</p>}
    </>
  );
}

function Section({ number, title, children }: { number: number; title: string; children: ReactNode }) {
  return <section className="rounded-2xl border border-border bg-surface p-5 shadow-sm sm:p-7"><div className="mb-6 flex items-center gap-3"><span className="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-gradient-gold font-bold text-ink">{number}</span><h2 className="font-display text-xl font-semibold text-text">{title}</h2></div>{children}</section>;
}

function ReadOnly({ label, value, icon }: { label: string; value: string; icon?: ReactNode }) {
  return <div><p className="flex items-center gap-2 text-xs font-semibold text-text-muted">{icon}{label}</p><p className="mt-1 break-words font-semibold text-text"><bdi>{value}</bdi></p></div>;
}

const inputClass = "mt-2 w-full rounded-xl border bg-surface px-4 py-3 text-base font-normal text-text focus:border-gold-primary";

function Input({ label, icon, error, required, ...props }: { label: string; name: string; type?: string; icon?: ReactNode; error?: string; required?: boolean; defaultValue?: string; maxLength?: number; autoComplete?: string }) {
  return (
    <label className="block text-sm font-semibold text-text">
      <span className="flex items-center gap-2">{icon}{label}{required && " *"}</span>
      <input className={`${inputClass} ${error ? "border-error" : "border-border-strong"}`} required={required} {...props} />
      {error && <span data-error className="mt-1 block text-xs text-error">{error}</span>}
    </label>
  );
}

function SelectInput({ label, error, required, onChange, children, ...props }: { label: string; name: string; error?: string; required?: boolean; value?: string; defaultValue?: string; onChange?: (value: string) => void; children: ReactNode }) {
  return (
    <label className="block text-sm font-semibold text-text">
      {label}{required && " *"}
      <select className={`${inputClass} ${error ? "border-error" : "border-border-strong"}`} required={required} onChange={onChange && ((event) => onChange(event.target.value))} {...props}>{children}</select>
      {error && <span data-error className="mt-1 block text-xs text-error">{error}</span>}
    </label>
  );
}
