"use client";

import { useCallback, useEffect, useMemo, useState } from "react";
import clsx from "clsx";
import { MessageCircle, Package, Phone, RefreshCw, Search, X } from "lucide-react";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Field } from "@/components/ui/field";
import { Select } from "@/components/ui/select";
import { Textarea } from "@/components/ui/textarea";
import { openConversationModal } from "@/components/whatsapp/conversation-modal";
import {
  BRANDS,
  ORDER_STATUSES,
  listOrders,
  orderCounts,
  updateOrder,
  type Brand,
  type OrderStatus,
  type ShopOrder,
} from "@/lib/shop";

const SOURCE_LABELS: Record<ShopOrder["source"], string> = {
  whatsapp: "Bot WhatsApp",
  site: "Site",
  staff: "Équipe",
  other: "Autre",
};

function statusMeta(id: OrderStatus) {
  return ORDER_STATUSES.find((s) => s.id === id) ?? ORDER_STATUSES[0];
}

function displayPhone(phone: string): string {
  return phone.startsWith("212") && phone.length === 12 ? `0${phone.slice(3)}` : `+${phone}`;
}

function when(iso: string): string {
  return new Date(iso).toLocaleString("fr-FR", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" });
}

function itemsText(o: ShopOrder): string {
  return (o.items ?? []).map((i) => `${i.qty} × ${i.label}`).join(" + ") || "—";
}

/**
 * The orders CRM (Fertiman, Biofert): every COD order taken by the WhatsApp
 * bot, the landing page or the team, to confirm by phone, ship with Ameex and
 * follow until delivery.
 */
export default function OrdersPage() {
  const [brand, setBrand] = useState<Brand | "">("");
  const [status, setStatus] = useState<OrderStatus>("nouveau");
  const [q, setQ] = useState("");
  const [search, setSearch] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [page, setPage] = useState(1);
  const [orders, setOrders] = useState<ShopOrder[]>([]);
  const [lastPage, setLastPage] = useState(1);
  const [counts, setCounts] = useState<Record<string, { count: number; mad: number }>>({});
  const [selected, setSelected] = useState<ShopOrder | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    setLoading(true);
    setError(null);
    try {
      const filters = { brand: brand || undefined, from: from || undefined, to: to || undefined };
      const [list, c] = await Promise.all([
        listOrders({ ...filters, status, q: search || undefined, page }),
        orderCounts(filters),
      ]);
      setOrders(list.orders);
      setLastPage(list.meta?.last_page ?? 1);
      setCounts(c);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Chargement impossible.");
    } finally {
      setLoading(false);
    }
  }, [brand, status, search, from, to, page]);

  useEffect(() => {
    load();
  }, [load]);

  // New orders arrive from the bot at any time.
  useEffect(() => {
    const t = setInterval(load, 60_000);
    return () => clearInterval(t);
  }, [load]);

  const delivered = counts.livre?.count ?? 0;
  const returned = counts.retour?.count ?? 0;
  const deliveryRate = delivered + returned > 0 ? Math.round((delivered / (delivered + returned)) * 100) : null;
  const confirmedTotal = useMemo(
    () => ["confirme", "envoye", "livre", "retour"].reduce((n, s) => n + (counts[s]?.count ?? 0), 0),
    [counts],
  );
  const allTotal = useMemo(() => Object.values(counts).reduce((n, c) => n + c.count, 0), [counts]);

  const onSaved = (o: ShopOrder) => {
    setSelected(null);
    setOrders((list) => (o.status === status ? list.map((x) => (x.id === o.id ? o : x)) : list.filter((x) => x.id !== o.id)));
    orderCounts({ brand: brand || undefined, from: from || undefined, to: to || undefined }).then(setCounts).catch(() => {});
  };

  return (
    <div className="mx-auto flex max-w-7xl flex-col gap-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex items-center gap-3">
          <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-gold-primary/15 text-gold-primary">
            <Package className="h-6 w-6" aria-hidden="true" />
          </span>
          <div>
            <h1 className="font-display text-2xl font-bold text-text sm:text-3xl">Commandes</h1>
            <p className="text-sm text-text-muted">Commandes à confirmer, envoyer avec Ameex et suivre jusqu’à la livraison.</p>
          </div>
        </div>
        <Button variant="secondary" size="sm" onClick={load} isLoading={loading}>
          <RefreshCw className="me-1.5 h-4 w-4" aria-hidden="true" /> Actualiser
        </Button>
      </div>

      <Card radius="md" className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <Select label="Marque" value={brand} onChange={(e) => { setBrand(e.target.value as Brand | ""); setPage(1); }}>
          <option value="">Toutes</option>
          {BRANDS.map((b) => (
            <option key={b.id} value={b.id}>{b.label}</option>
          ))}
        </Select>
        <Field label="Du" type="date" value={from} onChange={(e) => { setFrom(e.target.value); setPage(1); }} />
        <Field label="Au" type="date" value={to} onChange={(e) => { setTo(e.target.value); setPage(1); }} />
        <form
          onSubmit={(e) => { e.preventDefault(); setSearch(q.trim()); setPage(1); }}
          className="flex items-end gap-2"
        >
          <div className="flex-1">
            <Field label="Recherche" placeholder="Nom, téléphone, ville, code Ameex" value={q} onChange={(e) => setQ(e.target.value)} />
          </div>
          <Button type="submit" variant="secondary" size="sm" aria-label="Rechercher"><Search className="h-4 w-4" /></Button>
        </form>
      </Card>

      <div className="grid gap-3 sm:grid-cols-3">
        <Card radius="md"><p className="text-sm text-text-muted">Commandes (période)</p><p className="text-2xl font-bold text-text">{allTotal}</p></Card>
        <Card radius="md"><p className="text-sm text-text-muted">Confirmées</p><p className="text-2xl font-bold text-text">{confirmedTotal}{allTotal > 0 && <span className="ms-2 text-base text-text-muted">({Math.round((confirmedTotal / allTotal) * 100)}%)</span>}</p></Card>
        <Card radius="md"><p className="text-sm text-text-muted">Taux de livraison</p><p className="text-2xl font-bold text-text">{deliveryRate === null ? "—" : `${deliveryRate}%`}</p><p className="text-xs text-text-muted">{(counts.livre?.mad ?? 0).toLocaleString("fr-FR")} DH livrés</p></Card>
      </div>

      <div className="flex flex-wrap gap-2" role="tablist">
        {ORDER_STATUSES.map((s) => (
          <button
            key={s.id}
            role="tab"
            aria-selected={status === s.id}
            onClick={() => { setStatus(s.id); setPage(1); }}
            className={clsx(
              "rounded-full border px-3.5 py-1.5 text-sm font-semibold transition",
              status === s.id ? "border-gold-primary bg-gold-primary/15 text-gold-primary" : "border-border text-text-muted hover:border-gold-primary",
            )}
          >
            {s.label} <span className="ms-1 opacity-80">{counts[s.id]?.count ?? 0}</span>
          </button>
        ))}
      </div>

      {error && <Alert tone="error">{error}</Alert>}

      <Card radius="md" className="overflow-x-auto p-0 sm:p-0">
        <table className="w-full min-w-[56rem] text-sm">
          <thead className="border-b border-border text-start text-xs uppercase text-text-muted">
            <tr>
              <th className="px-4 py-3 text-start">#</th>
              <th className="px-4 py-3 text-start">Date</th>
              <th className="px-4 py-3 text-start">Client</th>
              <th className="px-4 py-3 text-start">Ville</th>
              <th className="px-4 py-3 text-start">Commande</th>
              <th className="px-4 py-3 text-end">Total</th>
              <th className="px-4 py-3 text-start">Source</th>
              <th className="px-4 py-3 text-start">Statut</th>
            </tr>
          </thead>
          <tbody>
            {orders.length === 0 && (
              <tr><td colSpan={8} className="px-4 py-10 text-center text-text-muted">{loading ? "Chargement…" : "Aucune commande ici."}</td></tr>
            )}
            {orders.map((o) => (
              <tr key={o.id} onClick={() => setSelected(o)} className="cursor-pointer border-b border-border last:border-0 hover:bg-surface-muted">
                <td className="px-4 py-3 font-semibold text-text">{o.id}</td>
                <td className="px-4 py-3 text-text-muted">{when(o.created_at)}</td>
                <td className="px-4 py-3">
                  <p className="font-semibold text-text">{o.customer_name || "—"}</p>
                  <p className="text-xs text-text-muted" dir="ltr">{displayPhone(o.phone)}</p>
                </td>
                <td className="px-4 py-3 text-text">{o.city || "—"}</td>
                <td className="px-4 py-3 text-text">
                  <span className="me-1.5 text-xs font-bold uppercase text-gold-primary">{o.brand}</span>
                  {itemsText(o)}
                </td>
                <td className="px-4 py-3 text-end font-semibold text-text">{o.total_mad.toLocaleString("fr-FR")} DH</td>
                <td className="px-4 py-3 text-text-muted">{SOURCE_LABELS[o.source] ?? o.source}</td>
                <td className="px-4 py-3"><Badge tone={statusMeta(o.status).tone}>{statusMeta(o.status).label}</Badge></td>
              </tr>
            ))}
          </tbody>
        </table>
      </Card>

      {lastPage > 1 && (
        <div className="flex items-center justify-center gap-3">
          <Button variant="secondary" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>Précédent</Button>
          <span className="text-sm text-text-muted">Page {page} / {lastPage}</span>
          <Button variant="secondary" size="sm" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>Suivant</Button>
        </div>
      )}

      {selected && <OrderPanel order={selected} onClose={() => setSelected(null)} onSaved={onSaved} />}
    </div>
  );
}

function OrderPanel({ order, onClose, onSaved }: { order: ShopOrder; onClose: () => void; onSaved: (o: ShopOrder) => void }) {
  const [form, setForm] = useState({
    customer_name: order.customer_name ?? "",
    phone: displayPhone(order.phone),
    city: order.city ?? "",
    address: order.address ?? "",
    ameex_code: order.ameex_code ?? "",
    notes: order.notes ?? "",
  });
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const save = async (status?: OrderStatus) => {
    setSaving(true);
    setError(null);
    try {
      const saved = await updateOrder(order.id, {
        customer_name: form.customer_name || null,
        phone: form.phone,
        city: form.city || null,
        address: form.address || null,
        ameex_code: form.ameex_code || null,
        notes: form.notes || null,
        ...(status ? { status } : {}),
      });
      onSaved(saved);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Enregistrement impossible.");
    } finally {
      setSaving(false);
    }
  };

  const set = (k: keyof typeof form) => (e: { target: { value: string } }) => setForm({ ...form, [k]: e.target.value });
  const wa = `https://wa.me/${order.phone}`;

  return (
    <div className="fixed inset-0 z-50 flex justify-end bg-black/40" onClick={onClose}>
      <div className="flex h-full w-full max-w-lg flex-col gap-4 overflow-y-auto bg-surface p-5 shadow-xl" onClick={(e) => e.stopPropagation()}>
        <div className="flex items-start justify-between gap-3">
          <div>
            <h2 className="font-display text-xl font-bold text-text">Commande #{order.id}</h2>
            <p className="text-sm text-text-muted">
              {order.brand.toUpperCase()} · {SOURCE_LABELS[order.source]} · {when(order.created_at)}
              {order.call_attempts > 0 && ` · ${order.call_attempts} appel(s) sans réponse`}
            </p>
          </div>
          <button onClick={onClose} aria-label="Fermer" className="rounded p-1 text-text-muted hover:text-text"><X className="h-5 w-5" /></button>
        </div>

        <Card radius="md" className="bg-surface-muted">
          <p className="font-semibold text-text">{itemsText(order)}</p>
          <p className="text-lg font-bold text-gold-primary">{order.total_mad.toLocaleString("fr-FR")} DH</p>
        </Card>

        <div className="flex flex-wrap gap-2">
          <a href={`tel:${displayPhone(order.phone)}`} className="inline-flex items-center gap-1.5 rounded-sm border border-border-strong px-3 py-2 text-sm font-semibold text-text hover:border-gold-primary">
            <Phone className="h-4 w-4" /> Appeler
          </a>
          <a href={wa} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 rounded-sm border border-border-strong px-3 py-2 text-sm font-semibold text-text hover:border-gold-primary">
            <MessageCircle className="h-4 w-4" /> WhatsApp
          </a>
          {order.conversation_id && (
            <button onClick={() => openConversationModal(order.conversation_id as number)} className="inline-flex items-center gap-1.5 rounded-sm border border-border-strong px-3 py-2 text-sm font-semibold text-text hover:border-gold-primary">
              Voir la conversation
            </button>
          )}
        </div>

        {error && <Alert tone="error">{error}</Alert>}

        <div className="grid gap-3">
          <Field label="Nom" value={form.customer_name} onChange={set("customer_name")} />
          <Field label="Téléphone" value={form.phone} onChange={set("phone")} dir="ltr" />
          <Field label="Ville" value={form.city} onChange={set("city")} />
          <Textarea label="Adresse" value={form.address} onChange={set("address")} rows={2} />
          <Field label="Code Ameex" value={form.ameex_code} onChange={set("ameex_code")} />
          <Textarea label="Notes" value={form.notes} onChange={set("notes")} rows={3} />
        </div>

        <div className="flex flex-wrap gap-2 border-t border-border pt-4">
          <Button size="sm" isLoading={saving} onClick={() => save()}>Enregistrer</Button>
          {order.status !== "confirme" && <Button size="sm" variant="secondary" disabled={saving} onClick={() => save("confirme")}>✅ Confirmée</Button>}
          {order.status !== "injoignable" && <Button size="sm" variant="secondary" disabled={saving} onClick={() => save("injoignable")}>📵 Injoignable</Button>}
          {order.status !== "envoye" && <Button size="sm" variant="secondary" disabled={saving} onClick={() => save("envoye")}>🚚 Envoyée Ameex</Button>}
          {order.status !== "livre" && <Button size="sm" variant="secondary" disabled={saving} onClick={() => save("livre")}>💰 Livrée</Button>}
          {order.status !== "retour" && <Button size="sm" variant="secondary" disabled={saving} onClick={() => save("retour")}>↩️ Retour</Button>}
          {order.status !== "annule" && <Button size="sm" variant="destructive" disabled={saving} onClick={() => save("annule")}>Annuler</Button>}
        </div>
      </div>
    </div>
  );
}
