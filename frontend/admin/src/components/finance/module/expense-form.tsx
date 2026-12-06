"use client";

import { useEffect, useState, type FormEvent } from "react";
import clsx from "clsx";
import { Button } from "@/components/ui/button";
import { Combobox } from "@/components/ui/combobox";
import { Field } from "@/components/ui/field";
import { Select } from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { ApiError } from "@/lib/api";
import { useAuth } from "@/lib/auth-context";
import { createCategory, createExpense, getExpenseOptions, updateExpense } from "@/lib/finance-module";
import { modal } from "@/lib/modal";
import type { ChargedParty, Expense, ExpenseOptions, ExpenseValues, FundingSource } from "@/types/finance-module";
import { LABELS, todayIso } from "./finance-ui";

function Choice<T extends string>({ legend, value, options, onChange }: { legend: string; value: T; options: [T, string, string?][]; onChange: (value: T) => void }) {
  return (
    <fieldset className="flex flex-col gap-2">
      <legend className="mb-2 text-sm font-bold text-text">{legend}</legend>
      <div className="grid grid-cols-1 gap-2 sm:grid-flow-col sm:auto-cols-fr">
        {options.map(([key, label, hint]) => (
          <button key={key} type="button" onClick={() => onChange(key)} aria-pressed={value === key}
            className={clsx("flex min-h-11 flex-col items-start justify-center rounded-lg border-[1.5px] px-3 py-2 text-start text-sm font-semibold transition-colors",
              value === key ? "border-gold-primary bg-gold-primary/10 text-text" : "border-border text-text-muted hover:border-border-strong")}>
            {label}
            {hint && <span className="text-xs font-normal text-text-muted">{hint}</span>}
          </button>
        ))}
      </div>
    </fieldset>
  );
}

export function ExpenseForm({ existing, onSaved, defaultPropertyId }: { existing?: Expense; onSaved: () => void; defaultPropertyId?: number }) {
  const { user } = useAuth();
  const [options, setOptions] = useState<ExpenseOptions | null>(null);
  const [values, setValues] = useState<ExpenseValues>(() => existing ? {
    scope: existing.scope, property_id: existing.property_id ? String(existing.property_id) : "", category_id: String(existing.category_id),
    paid_by: String(existing.paid_by), paid_on: existing.paid_on, label: existing.label, amount: String(existing.amount / 100),
    payment_method: existing.payment_method, funding_source: existing.funding_source, charged_to: existing.charged_to, rebillable: existing.rebillable, notes: existing.notes ?? "",
  } : {
    scope: defaultPropertyId ? "property" : "general", property_id: defaultPropertyId ? String(defaultPropertyId) : "", category_id: "", paid_by: user ? String(user.id) : "",
    paid_on: todayIso(), label: "", amount: "", payment_method: "cash", funding_source: "advance", charged_to: "agency", rebillable: false, notes: "",
  });
  const [receipt, setReceipt] = useState<File | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);
  const [newCategory, setNewCategory] = useState("");

  useEffect(() => {
    getExpenseOptions().then((result) => {
      setOptions(result);
      setValues((v) => ({ ...v, category_id: v.category_id || String(result.categories.find((c) => c.is_active)?.id ?? "") }));
    }).catch(() => modal.error("Impossible de charger les options."));
  }, []);

  const set = <K extends keyof ExpenseValues>(key: K, value: ExpenseValues[K]) => setValues((v) => ({ ...v, [key]: value }));
  const property = options?.properties.find((p) => String(p.id) === values.property_id);
  const isAdmin = user?.roles?.includes("Admin") ?? false;

  async function addCategory() {
    if (!newCategory.trim()) return;
    try {
      const category = await createCategory(newCategory.trim());
      setOptions((o) => (o ? { ...o, categories: [...o.categories, category] } : o));
      set("category_id", String(category.id));
      setNewCategory("");
    } catch (error) {
      modal.error(error instanceof ApiError ? error.message : "Catégorie non créée.");
    }
  }

  async function submit(event: FormEvent) {
    event.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      if (existing) await updateExpense(existing.id, values, receipt);
      else await createExpense(values, receipt);
      modal.close();
      onSaved();
    } catch (error) {
      if (error instanceof ApiError) {
        setErrors(Object.fromEntries(Object.entries(error.errors ?? {}).map(([key, messages]) => [key, Array.isArray(messages) ? String(messages[0]) : String(messages)])));
        if (!error.errors || !Object.keys(error.errors).length) modal.error(error.message);
      } else modal.error("Enregistrement impossible.");
    } finally {
      setSaving(false);
    }
  }

  if (!options) return <p className="p-4 text-sm text-text-muted">Chargement…</p>;

  const fundingHint: Record<FundingSource, string> = {
    advance: "Déduite de l’avance du collaborateur.",
    personal: "Ajoutée aux remboursements dus au collaborateur.",
    agency: "Payée directement par le compte bancaire de l’agence.",
  };

  return (
    <form onSubmit={submit} className="flex w-full max-w-2xl flex-col gap-5">
      <Choice legend="Type de dépense *" value={values.scope} onChange={(scope) => setValues((v) => ({ ...v, scope, charged_to: scope === "general" ? "agency" : v.charged_to, rebillable: scope === "general" ? false : v.rebillable }))}
        options={[["general", "Dépense générale de l’agence", "Bureau, publicité, abonnements…"], ["property", "Dépense liée à un appartement", "Charges d’un bien"]]} />

      {values.scope === "property" && (
        <div className="flex flex-col gap-3 rounded-xl border border-gold-primary/30 bg-gold-primary/5 p-4">
          <span className="text-sm font-bold text-text">Appartement *</span>
          <Combobox value={values.property_id} onChange={(v) => set("property_id", v)} ariaLabel="Appartement" placeholder="Choisir un bien" searchPlaceholder="Rechercher un bien…" emptyLabel="Aucun bien"
            options={options.properties.map((p) => ({ value: String(p.id), label: p.title }))} error={errors.property_id} />
          {property && (
            <p className="flex flex-wrap items-center gap-2 text-sm">
              <span className="text-text-muted">Contrat :</span>
              <span className="rounded-full bg-ink px-3 py-0.5 text-xs font-bold text-gold-secondary">{property.contract_type ? LABELS.contract[property.contract_type] : "Aucun contrat de gestion"}</span>
              {property.contract_type === "management" && property.commission_rate !== null && <span className="text-text-muted">commission {property.commission_rate} %</span>}
            </p>
          )}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div className="flex flex-col gap-2">
          <Select label="Catégorie *" value={values.category_id} onChange={(e) => set("category_id", e.target.value)} error={errors.category_id}>
            {options.categories.filter((c) => c.is_active || String(c.id) === values.category_id).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </Select>
          {isAdmin && (
            <div className="flex gap-2">
              <input aria-label="Nouvelle catégorie" value={newCategory} onChange={(e) => setNewCategory(e.target.value)} placeholder="Nouvelle catégorie" className="min-h-9 min-w-0 flex-1 rounded-md border border-border-strong bg-surface px-3 text-sm text-text" />
              <Button type="button" size="sm" variant="secondary" onClick={addCategory}>Ajouter</Button>
            </div>
          )}
        </div>
        <Select label="Collaborateur ayant payé *" value={values.paid_by} onChange={(e) => set("paid_by", e.target.value)} disabled={!options.can_manage} error={errors.paid_by}>
          {options.collaborators.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </Select>
        <Field label="Date du paiement *" type="date" value={values.paid_on} onChange={(e) => set("paid_on", e.target.value)} error={errors.paid_on} required />
        <Field label="Montant (MAD) *" inputMode="decimal" value={values.amount} onChange={(e) => set("amount", e.target.value.replace(",", "."))} error={errors.amount} required placeholder="0" />
      </div>
      <Field label="Désignation détaillée *" value={values.label} onChange={(e) => set("label", e.target.value)} error={errors.label} required maxLength={255} />

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Select label="Mode de paiement *" value={values.payment_method} onChange={(e) => set("payment_method", e.target.value as ExpenseValues["payment_method"])}>
          {Object.entries(LABELS.method).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
        </Select>
        <Select label="Source des fonds *" value={values.funding_source} onChange={(e) => set("funding_source", e.target.value as FundingSource)}>
          {Object.entries(LABELS.funding).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
        </Select>
      </div>
      <p className="-mt-2 rounded-lg bg-surface-muted px-3 py-2 text-xs text-text-muted">{fundingHint[values.funding_source]}</p>

      {values.scope === "property" && (
        <>
          <Choice<ChargedParty> legend="Partie supportant la charge *" value={values.charged_to}
            onChange={(charged_to) => setValues((v) => ({ ...v, charged_to, rebillable: charged_to !== "agency" }))}
            options={[["agency", "Agence"], ["owner", "Propriétaire"], ["tenant", "Locataire"]]} />
          {values.charged_to !== "agency" && (
            <label className="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-border px-3 py-2">
              <input type="checkbox" checked={values.rebillable} onChange={(e) => set("rebillable", e.target.checked)} className="h-5 w-5 accent-[var(--color-gold-primary)]" />
              <span className="text-sm"><span className="font-semibold text-text">Dépense refacturable</span><span className="block text-xs text-text-muted">Apparaît dans « À refacturer » et dans le relevé du {values.charged_to === "owner" ? "propriétaire" : "locataire"}.</span></span>
            </label>
          )}
        </>
      )}

      <div className="flex flex-col gap-2">
        <label htmlFor="expense-receipt" className="text-sm font-bold text-text">Facture, photo ou justificatif PDF</label>
        <input id="expense-receipt" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,application/pdf,image/*" onChange={(e) => setReceipt(e.target.files?.[0] ?? null)}
          className="rounded-lg border border-dashed border-border-strong bg-surface-muted p-3 text-sm text-text file:me-3 file:rounded-full file:border-0 file:bg-ink file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-gold-secondary" />
        <span className="text-xs text-text-muted">{existing?.has_receipt && !receipt ? `Justificatif actuel : ${existing.receipt_name ?? "fichier"}` : "PDF, JPG, PNG · 10 Mo max"}</span>
        {errors.receipt && <span className="text-xs text-error">{errors.receipt}</span>}
      </div>
      <Textarea label="Commentaire (facultatif)" value={values.notes} onChange={(e) => set("notes", e.target.value)} rows={3} />

      {!options.can_manage && <p className="text-xs text-text-muted">Votre dépense sera envoyée pour validation.</p>}
      <div className="flex justify-end gap-2">
        <Button type="button" variant="secondary" onClick={() => modal.close()}>Annuler</Button>
        <Button type="submit" disabled={saving}>{saving ? "Enregistrement…" : "Enregistrer la dépense"}</Button>
      </div>
    </form>
  );
}
