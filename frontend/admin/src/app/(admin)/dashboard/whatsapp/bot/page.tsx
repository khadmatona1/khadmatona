"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import clsx from "clsx";
import { ArrowLeft, Bot, FileText, RotateCcw, Trash2, Upload } from "lucide-react";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Field } from "@/components/ui/field";
import { Textarea } from "@/components/ui/textarea";
import { useAuth } from "@/lib/auth-context";
import { deleteLeadBotPdf, getLeadBot, updateLeadBot, uploadLeadBotPdf, type LeadBotSettings } from "@/lib/lead-bot";

const MAX_PDF_MB = 15;

function formatSize(bytes: number): string {
  return bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} Mo` : `${Math.max(1, Math.round(bytes / 1024))} Ko`;
}

/**
 * The owner's control page for the free WhatsApp lead bot: on/off, hours,
 * every message it sends (Darija), and the PDF it sends after its thank-you.
 */
export default function LeadBotPage() {
  const { user } = useAuth();
  const isAdmin = user?.roles?.includes("Admin") ?? false;

  const [settings, setSettings] = useState<LeadBotSettings | null>(null);
  const [texts, setTexts] = useState<Record<string, string>>({});
  const [caption, setCaption] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [uploading, setUploading] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);

  const apply = (s: LeadBotSettings) => {
    setSettings(s);
    setTexts(Object.fromEntries(s.texts.map((t) => [t.key, t.value])));
    setCaption(s.pdf_caption ?? "");
  };

  useEffect(() => {
    if (!isAdmin) return;
    getLeadBot()
      .then(apply)
      .catch((e) => setError(e instanceof Error ? e.message : "Chargement impossible."));
  }, [isAdmin]);

  const run = async (action: () => Promise<LeadBotSettings>, done: string) => {
    setError(null);
    setNotice(null);
    try {
      apply(await action());
      setNotice(done);
    } catch (e) {
      setError(e instanceof Error ? e.message : "L’enregistrement a échoué.");
    }
  };

  if (!isAdmin) {
    return <Alert tone="warning">Cette page est réservée à l’administrateur.</Alert>;
  }
  if (!settings) {
    return error ? <Alert tone="error">{error}</Alert> : <p className="text-sm text-text-muted">Chargement…</p>;
  }

  const dirty = settings.texts.some((t) => (texts[t.key] ?? "") !== t.value) || caption !== (settings.pdf_caption ?? "");

  const saveTexts = async () => {
    setSaving(true);
    await run(() => updateLeadBot({ texts, pdf_caption: caption.trim() === "" ? null : caption }), "Les messages sont enregistrés. Le bot les utilise dès maintenant.");
    setSaving(false);
  };

  const onFile = async (file: File | undefined) => {
    if (!file) return;
    if (file.size > MAX_PDF_MB * 1024 * 1024) {
      setError(`Le PDF dépasse ${MAX_PDF_MB} Mo.`);
      return;
    }
    setUploading(true);
    await run(() => uploadLeadBotPdf(file), "PDF enregistré. Le bot l’envoie après son message de remerciement.");
    setUploading(false);
    if (fileInput.current) fileInput.current.value = "";
  };

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-[#DCFCE7] text-[#15803D]">
            <Bot className="h-6 w-6" aria-hidden="true" />
          </span>
          <div>
            <h1 className="font-display text-2xl font-bold text-text sm:text-3xl">Bot WhatsApp</h1>
            <p className="text-sm text-text-muted">Les réponses automatiques envoyées aux nouveaux clients (gratuit).</p>
          </div>
        </div>
        <Link href="/dashboard/whatsapp" className="inline-flex items-center gap-1.5 text-sm font-semibold text-gold-primary hover:underline">
          <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Retour au CRM
        </Link>
      </div>

      {error && <Alert tone="error">{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}

      <Card className="flex flex-col gap-4">
        <h2 className="text-lg font-bold text-text">Fonctionnement</h2>
        <label className="flex items-center justify-between gap-4">
          <span>
            <span className="block font-semibold text-text">Bot activé</span>
            <span className="text-sm text-text-muted">Éteint, aucun message automatique n’est envoyé.</span>
          </span>
          <button
            type="button"
            role="switch"
            aria-checked={settings.enabled}
            onClick={() => run(() => updateLeadBot({ enabled: !settings.enabled }), settings.enabled ? "Bot éteint." : "Bot allumé.")}
            className={clsx("relative h-7 w-12 shrink-0 rounded-full transition-colors", settings.enabled ? "bg-[#16A34A]" : "bg-border-strong")}
          >
            <span className={clsx("absolute top-1 h-5 w-5 rounded-full bg-white shadow transition-all", settings.enabled ? "start-6" : "start-1")} />
          </button>
        </label>
        <fieldset className="flex flex-col gap-2">
          <legend className="mb-1 font-semibold text-text">Horaires</legend>
          {(
            [
              ["evening", `Seulement le soir et la nuit (${settings.office_closes}h – ${settings.office_opens}h), l’équipe répond le jour`],
              ["always", "Toute la journée"],
            ] as const
          ).map(([value, label]) => (
            <label key={value} className="flex items-center gap-2 text-sm">
              <input
                type="radio"
                name="hours"
                checked={settings.hours === value}
                onChange={() => run(() => updateLeadBot({ hours: value }), "Horaires enregistrés.")}
              />
              {label}
            </label>
          ))}
        </fieldset>
        <p className="text-sm text-text-muted">
          Après le budget, le bot cherche automatiquement les biens publiés sur le site (achat : budget à budget + 10 millions de centimes ;
          location : prix proche, à la nuit ou au mois) et envoie jusqu’à 3 liens.
        </p>
      </Card>

      <Card className="flex flex-col gap-4">
        <div>
          <h2 className="text-lg font-bold text-text">PDF envoyé aux clients</h2>
          <p className="text-sm text-text-muted">Envoyé automatiquement après le message de remerciement (catalogue, brochure…). PDF, {MAX_PDF_MB} Mo max.</p>
        </div>
        {settings.pdf ? (
          <div className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-border bg-surface-muted px-4 py-3">
            <a href={settings.pdf.url} target="_blank" rel="noreferrer" className="flex items-center gap-2 font-semibold text-text hover:underline">
              <FileText className="h-5 w-5 text-error" aria-hidden="true" />
              {settings.pdf.name}
              <span className="text-sm font-normal text-text-muted">({formatSize(settings.pdf.size)})</span>
            </a>
            <Button variant="secondary" size="sm" onClick={() => run(deleteLeadBotPdf, "PDF supprimé.")}>
              <Trash2 className="me-1 inline h-4 w-4" aria-hidden="true" /> Supprimer
            </Button>
          </div>
        ) : (
          <p className="text-sm text-text-muted">Aucun PDF pour l’instant.</p>
        )}
        <input ref={fileInput} type="file" accept="application/pdf,.pdf" className="hidden" onChange={(e) => onFile(e.target.files?.[0])} />
        <div className="flex flex-wrap items-center gap-4">
          <Button variant="secondary" isLoading={uploading} onClick={() => fileInput.current?.click()}>
            <Upload className="me-1 inline h-4 w-4" aria-hidden="true" /> {settings.pdf ? "Remplacer le PDF" : "Importer un PDF"}
          </Button>
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={settings.pdf_send}
              onChange={() => run(() => updateLeadBot({ pdf_send: !settings.pdf_send }), "Enregistré.")}
            />
            Envoyer le PDF aux clients
          </label>
        </div>
        <Field
          label="Texte avec le PDF (optionnel)"
          dir="auto"
          maxLength={500}
          value={caption}
          onChange={(e) => setCaption(e.target.value)}
          placeholder="مثلا: هادا الكتالوج ديالنا 📄"
        />
      </Card>

      <Card className="flex flex-col gap-5">
        <div>
          <h2 className="text-lg font-bold text-text">Messages du bot</h2>
          <p className="text-sm text-text-muted">
            Modifiez librement. <code>{"{name}"}</code> est remplacé par le prénom du client. Les boutons (acheter / louer, quartiers, budgets) restent fixes.
          </p>
        </div>
        {settings.texts.map((t) => {
          const value = texts[t.key] ?? "";
          const isDefault = value.trim() === t.default.trim();
          return (
            <div key={t.key} className="flex flex-col gap-1.5">
              <Textarea
                label={t.label}
                hint={t.help}
                dir="auto"
                rows={Math.min(6, Math.max(2, value.split("\n").length + 1))}
                className="min-h-0"
                maxLength={settings.max_length}
                value={value}
                onChange={(e) => setTexts((prev) => ({ ...prev, [t.key]: e.target.value }))}
              />
              {!isDefault && (
                <button
                  type="button"
                  className="inline-flex items-center gap-1 self-start text-xs font-semibold text-gold-primary hover:underline"
                  onClick={() => setTexts((prev) => ({ ...prev, [t.key]: t.default }))}
                >
                  <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" /> Texte d’origine
                </button>
              )}
            </div>
          );
        })}
        <div className="sticky bottom-3 flex justify-end">
          <Button onClick={saveTexts} isLoading={saving} disabled={!dirty}>
            Enregistrer les messages
          </Button>
        </div>
      </Card>
    </div>
  );
}
