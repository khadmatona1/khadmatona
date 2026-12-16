"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import clsx from "clsx";
import { ArrowLeft, Bot, Plus, Trash2 } from "lucide-react";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Field } from "@/components/ui/field";
import { Select } from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { useAuth } from "@/lib/auth-context";
import { BRANDS, getShopBot, updateShopBot, type Brand, type ShopBotSettings, type ShopPack } from "@/lib/shop";

/**
 * The owner's page for a shop's WhatsApp AI bot (Fertiman, Biofert): on/off,
 * monthly cap, packs and prices it may sell, and the product facts it uses.
 */
export default function ShopBotPage() {
  const { user } = useAuth();
  const isAdmin = user?.roles?.includes("Admin") ?? false;
  const [brand, setBrand] = useState<Brand>("fertiman");
  const [s, setS] = useState<ShopBotSettings | null>(null);
  const [packs, setPacks] = useState<ShopPack[]>([]);
  const [form, setForm] = useState({ model: "", cap: "300", scope: "meta" as "meta" | "all", instructions: "" });
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const apply = (v: ShopBotSettings) => {
    setS(v);
    setPacks(v.catalog);
    setForm({ model: v.ai_model, cap: String(v.ai_cap_mad), scope: v.ai_scope, instructions: v.instructions ?? "" });
  };

  useEffect(() => {
    if (!isAdmin) return;
    getShopBot(brand).then(apply).catch((e) => setError(e instanceof Error ? e.message : "Chargement impossible."));
  }, [brand, isAdmin]);

  const save = async (values: Parameters<typeof updateShopBot>[1], done: string) => {
    setSaving(true);
    setError(null);
    setNotice(null);
    try {
      apply(await updateShopBot(brand, values));
      setNotice(done);
    } catch (e) {
      setError(e instanceof Error ? e.message : "L’enregistrement a échoué.");
    } finally {
      setSaving(false);
    }
  };

  if (!isAdmin) return <Alert tone="warning">Cette page est réservée à l’administrateur.</Alert>;

  const spentPct = s && s.ai_cap_mad > 0 ? Math.min(100, (s.month.spent_mad / s.ai_cap_mad) * 100) : 0;
  const setPack = (i: number, k: keyof ShopPack, v: string) =>
    setPacks(packs.map((p, j) => (j === i ? { ...p, [k]: k === "price_mad" ? Math.max(0, Math.round(Number(v) || 0)) : v } : p)));

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-[#DCFCE7] text-[#15803D]">
            <Bot className="h-6 w-6" aria-hidden="true" />
          </span>
          <div>
            <h1 className="font-display text-2xl font-bold text-text sm:text-3xl">Bot boutique</h1>
            <p className="text-sm text-text-muted">L’assistant IA qui répond aux clients WhatsApp et prend les commandes.</p>
          </div>
        </div>
        <Link href="/dashboard/orders" className="inline-flex items-center gap-1.5 text-sm font-semibold text-gold-primary hover:underline">
          <ArrowLeft className="h-4 w-4" aria-hidden="true" /> Commandes
        </Link>
      </div>

      <div className="flex gap-2">
        {BRANDS.map((b) => (
          <button
            key={b.id}
            onClick={() => { if (b.id !== brand) { setS(null); setBrand(b.id); } }}
            className={clsx("rounded-full border px-4 py-1.5 text-sm font-semibold", brand === b.id ? "border-gold-primary bg-gold-primary/15 text-gold-primary" : "border-border text-text-muted")}
          >
            {b.label}
          </button>
        ))}
      </div>

      {error && <Alert tone="error">{error}</Alert>}
      {notice && <Alert tone="success">{notice}</Alert>}

      {!s ? (
        <p className="text-sm text-text-muted">Chargement…</p>
      ) : (
        <>
          {!s.claude_configured && <Alert tone="warning">La clé Claude (ANTHROPIC_API_KEY) n’est pas configurée sur le serveur.</Alert>}
          {s.numbers.length === 0 && (
            <Alert tone="warning">Aucun numéro WhatsApp n’est lié à {s.label}. Dans le CRM WhatsApp › Numéros, choisis la marque « {s.label} » sur le numéro.</Alert>
          )}

          <Card radius="md" className="flex flex-col gap-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
              <div>
                <p className="font-bold text-text">Bot {s.label} : {s.ai_enabled ? "activé ✅" : "désactivé"}</p>
                <p className="text-sm text-text-muted">
                  Numéros : {s.numbers.map((n) => n.display_phone || n.label).join(", ") || "aucun"}
                </p>
              </div>
              <Button
                variant={s.ai_enabled ? "destructive" : "primary"}
                isLoading={saving}
                onClick={() => save({ ai_enabled: !s.ai_enabled }, s.ai_enabled ? "Bot désactivé." : "Bot activé.")}
              >
                {s.ai_enabled ? "Désactiver" : "Activer"}
              </Button>
            </div>
            <div>
              <div className="mb-1 flex justify-between text-sm text-text-muted">
                <span>Ce mois : {s.month.spent_mad.toLocaleString("fr-FR")} / {s.ai_cap_mad} DH · {s.month.conversations} clients · {s.month.replies} réponses · {s.month.voice_notes} vocaux</span>
              </div>
              <div className="h-2 overflow-hidden rounded-full bg-surface-muted">
                <div className={clsx("h-full", spentPct >= 90 ? "bg-error" : "bg-gold-primary")} style={{ width: `${spentPct}%` }} />
              </div>
            </div>
            <div className="grid gap-3 sm:grid-cols-3">
              <Select label="Modèle" value={form.model} onChange={(e) => setForm({ ...form, model: e.target.value })}>
                {Object.entries(s.models).map(([id, label]) => (
                  <option key={id} value={id}>{label}</option>
                ))}
              </Select>
              <Field label="Plafond mensuel (DH)" type="number" min={0} value={form.cap} onChange={(e) => setForm({ ...form, cap: e.target.value })} />
              <Select label="Clients" value={form.scope} onChange={(e) => setForm({ ...form, scope: e.target.value as "meta" | "all" })}>
                <option value="meta">Pubs Meta seulement (messages gratuits)</option>
                <option value="all">Tous les nouveaux clients</option>
              </Select>
            </div>
          </Card>

          <Card radius="md" className="flex flex-col gap-3">
            <div>
              <h2 className="font-bold text-text">Packs et prix</h2>
              <p className="text-sm text-text-muted">Le bot ne vend que ces packs, à ces prix. Sans pack, il ne donne aucun prix.</p>
            </div>
            {packs.map((p, i) => (
              <div key={i} className="grid items-end gap-2 sm:grid-cols-[7rem_1fr_7rem_1fr_auto]">
                <Field label="Code" value={p.code} onChange={(e) => setPack(i, "code", e.target.value.replace(/[^A-Za-z0-9_-]/g, ""))} />
                <Field label="Pack" value={p.label} onChange={(e) => setPack(i, "label", e.target.value)} />
                <Field label="Prix (DH)" type="number" min={0} value={p.price_mad} onChange={(e) => setPack(i, "price_mad", e.target.value)} />
                <Field label="Détails" value={p.details} onChange={(e) => setPack(i, "details", e.target.value)} placeholder="ex. 1 mois de cure" />
                <button aria-label="Supprimer" onClick={() => setPacks(packs.filter((_, j) => j !== i))} className="mb-2 p-2 text-text-muted hover:text-error"><Trash2 className="h-4 w-4" /></button>
              </div>
            ))}
            <div>
              <Button variant="secondary" size="sm" onClick={() => setPacks([...packs, { code: `P${packs.length + 1}`, label: "", price_mad: 0, details: "" }])}>
                <Plus className="me-1 h-4 w-4" /> Ajouter un pack
              </Button>
            </div>
          </Card>

          <Card radius="md" className="flex flex-col gap-3">
            <Textarea
              label="Informations produit pour le bot"
              hint="Composition, utilisation, durée de la cure, délai et frais de livraison, réponses aux questions fréquentes… Le bot n’affirme rien d’autre."
              rows={12}
              maxLength={6000}
              value={form.instructions}
              onChange={(e) => setForm({ ...form, instructions: e.target.value })}
            />
          </Card>

          <div className="flex justify-end">
            <Button
              isLoading={saving}
              onClick={() =>
                save(
                  {
                    ai_model: form.model,
                    ai_cap_mad: Math.max(0, Math.round(Number(form.cap) || 0)),
                    ai_scope: form.scope,
                    instructions: form.instructions,
                    catalog: packs.filter((p) => p.code && p.label),
                  },
                  "Réglages enregistrés. Le bot les utilise dès maintenant.",
                )
              }
            >
              Enregistrer
            </Button>
          </div>
        </>
      )}
    </div>
  );
}
