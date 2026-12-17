"use client";

import { useEffect, useState } from "react";
import { useLoader } from "@/components/finance/module/finance-ui";
import clsx from "clsx";
import { ExternalLink, MessageCircle, Phone, Search, ShoppingBag } from "lucide-react";
import { listShopOrders, updateShopOrder, type ShopOrder, type ShopOrderList, type ShopOrderStatus } from "@/lib/shop";

const STATUS: { key: ShopOrderStatus; label: string; tone: string }[] = [
  { key: "new", label: "Nouvelles", tone: "bg-[#E7F0FF] text-[#0B4FD6] border-[#0B4FD6]" },
  { key: "no_answer", label: "Pas répondu", tone: "bg-[#F1F2F4] text-[#3A404B] border-[#8A919C]" },
  { key: "callback", label: "À rappeler", tone: "bg-[#FFF6DB] text-[#7A5600] border-[#E0A800]" },
  { key: "confirmed", label: "Confirmées", tone: "bg-[#E8F7EE] text-[#126B34] border-[#16A34A]" },
  { key: "shipped", label: "Expédiées", tone: "bg-[#EEE9FE] text-[#5B21B6] border-[#7C3AED]" },
  { key: "delivered", label: "Livrées", tone: "bg-[#DCFCE7] text-[#14532D] border-[#15803D]" },
  { key: "returned", label: "Retournées", tone: "bg-[#FFEDD5] text-[#9A3412] border-[#EA580C]" },
  { key: "cancelled", label: "Annulées", tone: "bg-[#FDECEC] text-[#9B1C1C] border-[#DC2626]" },
];
const LABEL = Object.fromEntries(STATUS.map((s) => [s.key, s])) as Record<ShopOrderStatus, (typeof STATUS)[number]>;

const ACTION: Record<ShopOrderStatus, string> = { new: "Nouvelle", no_answer: "Pas répondu", callback: "À rappeler", confirmed: "Confirmée", shipped: "Expédiée", delivered: "Livrée", returned: "Retournée", cancelled: "Annulée" };

const LANDING_URL = "/biofert/ma-al-ward";

function prettyPhone(phone: string) {
  const m = phone.match(/^\+212(\d)(\d{2})(\d{2})(\d{2})(\d{2})$/);
  return m ? `0${m[1]} ${m[2]} ${m[3]} ${m[4]} ${m[5]}` : phone;
}

const when = (iso: string) =>
  new Date(iso).toLocaleString("fr-FR", { timeZone: "Africa/Casablanca", day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" });

function OrderRow({ order, onSaved }: { order: ShopOrder; onSaved: (o: ShopOrder) => void }) {
  const [note, setNote] = useState(order.note ?? "");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const wa = order.phone.replace(/\D/g, "");

  const save = async (body: Parameters<typeof updateShopOrder>[1]) => {
    setBusy(true); setError("");
    try { onSaved(await updateShopOrder(order.id, body)); } catch { setError("Erreur, réessayez."); } finally { setBusy(false); }
  };

  return (
    <article className="rounded-2xl bg-white p-4 shadow-[0_2px_10px_rgba(16,24,40,.06)] ring-1 ring-[#E6E8EC]">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2">
            <span className="text-xs font-bold text-[#8A919C]">#{order.id}</span>
            <span className={clsx("rounded-full border px-2.5 py-0.5 text-xs font-bold", LABEL[order.status].tone)}>{ACTION[order.status]}</span>
            {order.call_attempts > 0 && <span className="text-xs text-[#8A919C]">{order.call_attempts} appel(s) sans réponse</span>}
          </div>
          <h3 className="mt-1 text-lg font-bold text-[#1A1D23]" dir="auto">{order.full_name}</h3>
          <p className="text-sm text-[#3A404B]" dir="auto">{order.city ?? "—"}{order.address ? ` · ${order.address}` : ""}</p>
        </div>
        <div className="text-end">
          <p className="text-xl font-extrabold text-[#C2245A]">{order.total} DH</p>
          <p className="text-sm text-[#3A404B]" dir="auto">{order.quantity} × {order.product_name} {order.brand ? `(${order.brand})` : ""}</p>
          <p className="text-xs text-[#8A919C]">{when(order.created_at)}</p>
        </div>
      </div>

      <div className="mt-3 flex flex-wrap gap-2">
        <a href={`tel:${order.phone}`} className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-[#0F1B33] px-4 text-sm font-semibold text-white"><Phone className="h-4 w-4" />{prettyPhone(order.phone)}</a>
        <a href={`https://wa.me/${wa}`} target="_blank" rel="noreferrer" className="inline-flex min-h-10 items-center gap-2 rounded-xl bg-[#25D366] px-4 text-sm font-semibold text-white"><MessageCircle className="h-4 w-4" />WhatsApp</a>
        <div className="flex items-center gap-1 rounded-xl bg-[#F4F5F7] p-1">
          <button type="button" disabled={busy || order.quantity <= 1} onClick={() => save({ quantity: order.quantity - 1 })} className="h-8 w-8 rounded-lg bg-white font-bold text-[#1A1D23] disabled:opacity-40">−</button>
          <span className="px-2 text-sm font-bold text-[#1A1D23]">Qté {order.quantity}</span>
          <button type="button" disabled={busy} onClick={() => save({ quantity: order.quantity + 1 })} className="h-8 w-8 rounded-lg bg-white font-bold text-[#1A1D23]">+</button>
        </div>
      </div>

      <div className="mt-3 flex flex-wrap gap-1.5">
        {STATUS.map((s) => (
          <button key={s.key} type="button" disabled={busy} onClick={() => save({ status: s.key })}
            className={clsx("min-h-9 rounded-xl border px-3 text-xs font-semibold transition", order.status === s.key ? s.tone : "border-[#DADDE3] bg-white text-[#3A404B] hover:border-[#8A919C]")}>
            {ACTION[s.key]}
          </button>
        ))}
      </div>

      <div className="mt-3 flex gap-2">
        <input value={note} onChange={(e) => setNote(e.target.value)} placeholder="Note (adresse exacte, heure de livraison…)" dir="auto"
          className="min-h-10 flex-1 rounded-xl border border-[#DADDE3] bg-white px-3 text-sm text-[#1A1D23]" />
        <button type="button" disabled={busy || note === (order.note ?? "")} onClick={() => save({ note })} className="rounded-xl bg-[#FFC629] px-4 text-sm font-bold text-[#1A1D23] disabled:opacity-40">Enregistrer</button>
      </div>
      {(error || order.handled_by_name || order.tracking?.utm_source) && (
        <p className="mt-2 text-xs text-[#8A919C]">
          {error && <span className="text-[#DC2626]">{error} </span>}
          {order.handled_by_name && <>Traité par {order.handled_by_name}. </>}
          {order.tracking?.utm_source && <>Source : {order.tracking.utm_source}{order.tracking.utm_campaign ? ` / ${order.tracking.utm_campaign}` : ""}</>}
        </p>
      )}
    </article>
  );
}

export function ShopOrdersPage() {
  const [tab, setTab] = useState<ShopOrderStatus | "all">("new");
  const [q, setQ] = useState("");
  const [query, setQuery] = useState("");
  const [page, setPage] = useState(1);
  const loader = useLoader(`shop-orders:${tab}:${query}:${page}`, () => listShopOrders({ status: tab, q: query, page }));
  const data: ShopOrderList | null = loader.data;
  const error = loader.error ? "Impossible de charger les commandes." : "";
  const load = loader.reload;

  useEffect(() => { const t = setTimeout(() => { setQuery(q.trim()); setPage(1); }, 350); return () => clearTimeout(t); }, [q]);

  const counts = data?.counts ?? {};
  const all = Object.values(counts).reduce((a, b) => a + (b ?? 0), 0);

  return (
    <div className="ads-light -m-4 flex min-h-full flex-col gap-5 bg-[linear-gradient(180deg,#FFF1F5_0%,#F6F7FB_40%,#F4F5F7_100%)] p-4 text-[#1A1D23] sm:-m-6 sm:p-6 md:-m-8 md:p-8">
      <header className="flex flex-wrap items-center justify-between gap-4">
        <div className="flex items-center gap-3">
          <span className="grid h-12 w-12 place-items-center rounded-xl bg-white p-1 shadow-sm">
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img src="/landing/biofert/logo.webp" alt="BIOFERT" className="h-full w-full object-contain" />
          </span>
          <div>
            <p className="text-xs font-extrabold tracking-[0.14em] text-[#C2245A] uppercase">Landing pages</p>
            <h1 className="text-2xl font-bold">Commandes (paiement à la livraison)</h1>
          </div>
        </div>
        <a href={LANDING_URL} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center gap-2 rounded-2xl bg-white px-4 text-sm font-semibold shadow-sm">
          <ExternalLink className="h-4 w-4" /> Voir la page « ماء الورد »
        </a>
      </header>

      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        {[
          { label: "Total commandes", value: all },
          { label: "Nouvelles à appeler", value: counts.new ?? 0 },
          { label: "Confirmées / expédiées", value: (counts.confirmed ?? 0) + (counts.shipped ?? 0) },
          { label: "CA confirmé", value: `${data?.confirmedTotal ?? 0} DH` },
        ].map((k) => (
          <div key={k.label} className="rounded-2xl bg-white p-4 shadow-[0_2px_10px_rgba(16,24,40,.06)]">
            <p className="text-xs font-semibold text-[#8A919C]">{k.label}</p>
            <p className="mt-1 text-2xl font-extrabold">{k.value}</p>
          </div>
        ))}
      </div>

      <div className="flex flex-wrap items-center gap-2">
        {[...STATUS.map((s) => ({ key: s.key as ShopOrderStatus | "all", label: s.label, n: counts[s.key] ?? 0 })), { key: "all" as const, label: "Toutes", n: all }].map((t) => (
          <button key={t.key} type="button" onClick={() => { setTab(t.key); setPage(1); }}
            className={clsx("inline-flex min-h-10 items-center gap-2 rounded-2xl px-4 text-sm font-semibold", tab === t.key ? "bg-[#FFC629] text-[#1A1D23]" : "bg-white text-[#3A404B] shadow-sm")}>
            {t.label}<span className="rounded-full bg-black/10 px-2 text-xs">{t.n}</span>
          </button>
        ))}
        <label className="ms-auto flex min-h-10 items-center gap-2 rounded-2xl bg-white px-3 shadow-sm">
          <Search className="h-4 w-4 text-[#8A919C]" />
          <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Nom, téléphone, ville" className="w-48 bg-transparent text-sm outline-none" />
        </label>
      </div>

      {error && <p className="rounded-xl bg-[#FDECEC] p-3 text-sm text-[#9B1C1C]">{error}</p>}
      {!data && !error && <div className="h-40 animate-pulse rounded-2xl bg-white" />}
      {data && data.orders.length === 0 && (
        <div className="flex flex-col items-center gap-2 rounded-2xl bg-white p-10 text-center text-[#8A919C]">
          <ShoppingBag className="h-8 w-8" />
          Aucune commande ici pour le moment.
        </div>
      )}
      <div className="grid gap-3 xl:grid-cols-2">
        {data?.orders.map((o) => (
          <OrderRow key={`${o.id}-${o.updated_at}`} order={o} onSaved={() => load()} />
        ))}
      </div>
      {data && data.lastPage > 1 && (
        <div className="flex items-center justify-center gap-3">
          <button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)} className="rounded-xl bg-white px-4 py-2 text-sm font-semibold shadow-sm disabled:opacity-40">Précédent</button>
          <span className="text-sm">{page} / {data.lastPage}</span>
          <button type="button" disabled={page >= data.lastPage} onClick={() => setPage(page + 1)} className="rounded-xl bg-white px-4 py-2 text-sm font-semibold shadow-sm disabled:opacity-40">Suivant</button>
        </div>
      )}
    </div>
  );
}
