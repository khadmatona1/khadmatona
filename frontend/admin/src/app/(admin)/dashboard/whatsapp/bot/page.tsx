"use client";

import { useEffect, useRef, useState } from "react";
import Link from "next/link";
import clsx from "clsx";
import { ArrowLeft, Bot, FileText, RotateCcw, Sparkles, Trash2, Upload } from "lucide-react";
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
  const [ai, setAi] = useState({ model: "", cap: "200", scope: "meta" as "meta" | "all", instructions: "", voiceReplies: true, voiceId: "" });
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);
  const [uploading, setUploading] = useState(false);
  const fileInput = useRef<HTMLInputElement>(null);

  const apply = (s: LeadBotSettings) => {
    setSettings(s);
    setTexts(Object.fromEntries(s.texts.map((t) => [t.key, t.value])));
    setCaption(s.pdf_caption ?? "");
    setAi({
      model: s.ai.model,
      cap: String(s.ai.cap_mad),
      scope: s.ai.scope,
      instructions: s.ai.instructions ?? "",
      voiceReplies: s.ai.voice_replies,
      voiceId: s.ai.voice_id ?? "",
    });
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

  const aiDirty =
    ai.model !== settings.ai.model ||
    ai.cap !== String(settings.ai.cap_mad) ||
    ai.scope !== settings.ai.scope ||
    ai.instructions !== (settings.ai.instructions ?? "") ||
    ai.voiceReplies !== settings.ai.voice_replies ||
    ai.voiceId !== (settings.ai.voice_id ?? "");
  const spentPct = settings.ai.cap_mad > 0 ? Math.min(100, (settings.ai.spent_mad / settings.ai.cap_mad) * 100) : 100;

  const saveAi = async () => {
    const cap = Math.max(0, Math.min(5000, Math.round(Number(ai.cap) || 0)));
    await run(
      () =>
        updateLeadBot({
          ai_model: ai.model,
          ai_cap_mad: cap,
          ai_scope: ai.scope,
          ai_instructions: ai.instructions.trim() === "" ? null : ai.instructions,
          ai_voice_replies: ai.voiceReplies,
          ai_voice_id: ai.voiceId.trim() === "" ? null : ai.voiceId.trim(),
        }),
      "Réglages de l’agent IA enregistrés.",
    );
  };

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
            <p className="text-sm text-text-muted">Les réponses automatiques envoyées aux nouveaux clients.</p>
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
        <div className="flex items-start justify-between gap-4">
          <div className="flex items-start gap-3">
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-[#EDE9FE] text-[#6D28D9]">
              <Sparkles className="h-5 w-5" aria-hidden="true" />
            </span>
            <div>
              <h2 className="text-lg font-bold text-text">Agent IA (payant, plafonné)</h2>
              <p className="text-sm text-text-muted">
                Répond comme une personne, comprend les vocaux et les photos, envoie les photos des biens et prend les rendez-vous de visite ou d’appel.
                Arrivé au plafond du mois, le bot gratuit reprend automatiquement.
              </p>
            </div>
          </div>
          <button
            type="button"
            role="switch"
            aria-label="Agent IA activé"
            aria-checked={settings.ai.enabled}
            disabled={!settings.ai.configured && !settings.ai.enabled}
            onClick={() => run(() => updateLeadBot({ ai_enabled: !settings.ai.enabled }), settings.ai.enabled ? "Agent IA éteint." : "Agent IA allumé.")}
            className={clsx(
              "relative h-7 w-12 shrink-0 rounded-full transition-colors disabled:opacity-40",
              settings.ai.enabled ? "bg-[#7C3AED]" : "bg-border-strong",
            )}
          >
            <span className={clsx("absolute top-1 h-5 w-5 rounded-full bg-white shadow transition-all", settings.ai.enabled ? "start-6" : "start-1")} />
          </button>
        </div>

        {!settings.ai.configured && (
          <Alert tone="warning">L’agent n’est pas encore connecté à Claude (clé API manquante). Il reste éteint tant que la clé n’est pas ajoutée.</Alert>
        )}
        {settings.ai.configured && !settings.ai.voice_configured && (
          <Alert tone="info">Vocaux : la clé ElevenLabs n’est pas ajoutée, l’agent demandera au client d’écrire.</Alert>
        )}

        <div className="flex flex-col gap-1.5">
          <div className="flex justify-between text-sm">
            <span className="font-semibold text-text">Dépense ce mois</span>
            <span className="text-text-muted">
              {settings.ai.spent_mad.toFixed(2)} DH / {settings.ai.cap_mad} DH
            </span>
          </div>
          <div className="h-2.5 overflow-hidden rounded-full bg-surface-muted">
            <div className={clsx("h-full rounded-full", spentPct >= 90 ? "bg-error" : "bg-[#7C3AED]")} style={{ width: `${spentPct}%` }} />
          </div>
          <p className="text-xs text-text-muted">
            {settings.ai.month.replies} appels à l’IA · {settings.ai.month.voice_notes} vocaux transcrits. Estimation ; les messages WhatsApp restent gratuits (l’agent s’arrête avant).
          </p>
        </div>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field
            label="Plafond par mois (DH)"
            type="number"
            min={0}
            max={5000}
            value={ai.cap}
            onChange={(e) => setAi((v) => ({ ...v, cap: e.target.value }))}
          />
          <label className="flex flex-col gap-2">
            <span className="text-sm font-bold text-text">Modèle</span>
            <select
              value={ai.model}
              onChange={(e) => setAi((v) => ({ ...v, model: e.target.value }))}
              className="w-full rounded-sm border-[1.5px] border-border-strong bg-surface px-3.5 py-2.5 text-[0.95rem] text-text"
            >
              {settings.ai.models.map((m) => (
                <option key={m.id} value={m.id}>
                  {m.label}
                </option>
              ))}
            </select>
            <span className="text-[0.76rem] text-text-muted">
              Opus : réponses les plus naturelles (environ 0,20 à 0,30 DH par réponse, soit ~700 réponses pour 200 DH). Haiku : environ 0,01 DH par réponse, un peu moins fin.
            </span>
          </label>
        </div>

        <fieldset className="flex flex-col gap-2">
          <legend className="mb-1 font-semibold text-text">Quels clients</legend>
          {(
            [
              ["meta", "Seulement les clients des pubs Facebook / Instagram (WhatsApp gratuit 3 jours)"],
              ["all", "Tous les nouveaux clients (Google, site… dans la limite des messages WhatsApp gratuits)"],
            ] as const
          ).map(([value, label]) => (
            <label key={value} className="flex items-center gap-2 text-sm">
              <input type="radio" name="ai-scope" checked={ai.scope === value} onChange={() => setAi((v) => ({ ...v, scope: value }))} />
              {label}
            </label>
          ))}
        </fieldset>

        {settings.ai.voice_configured && (
          <div className="flex flex-col gap-2">
            <label className="flex items-center gap-2 text-sm">
              <input type="checkbox" checked={ai.voiceReplies} onChange={(e) => setAi((v) => ({ ...v, voiceReplies: e.target.checked }))} />
              <span className="font-semibold text-text">Répondre par un vocal quand le client envoie un vocal</span>
            </label>
            {ai.voiceReplies && (
              <label className="flex flex-col gap-2">
                <span className="text-sm font-bold text-text">Voix (ElevenLabs)</span>
                {settings.ai.voices.length > 0 ? (
                  <select
                    value={ai.voiceId}
                    onChange={(e) => setAi((v) => ({ ...v, voiceId: e.target.value }))}
                    className="w-full rounded-sm border-[1.5px] border-border-strong bg-surface px-3.5 py-2.5 text-[0.95rem] text-text"
                  >
                    <option value="">Choisir une voix…</option>
                    {settings.ai.voices.map((v) => (
                      <option key={v.id} value={v.id}>
                        {v.name}
                      </option>
                    ))}
                  </select>
                ) : (
                  <input
                    value={ai.voiceId}
                    placeholder="ID de la voix ElevenLabs"
                    onChange={(e) => setAi((v) => ({ ...v, voiceId: e.target.value }))}
                    className="w-full rounded-sm border-[1.5px] border-border-strong bg-surface px-3.5 py-2.5 text-[0.95rem] text-text"
                  />
                )}
                <span className="text-[0.76rem] text-text-muted">
                  Utilise les crédits de votre compte ElevenLabs (pas le plafond en DH). Sans voix choisie, l’agent répond par écrit.
                </span>
              </label>
            )}
          </div>
        )}

        <Textarea
          label="Ce que l’agent doit savoir (optionnel)"
          hint="Adresse du bureau, conditions (ex. location minimum 3 nuits), frais d’agence, ce qu’il ne doit jamais dire…"
          dir="auto"
          rows={4}
          maxLength={settings.ai.max_instructions}
          value={ai.instructions}
          onChange={(e) => setAi((v) => ({ ...v, instructions: e.target.value }))}
        />
        <div className="flex justify-end">
          <Button onClick={saveAi} disabled={!aiDirty}>
            Enregistrer l’agent IA
          </Button>
        </div>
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
