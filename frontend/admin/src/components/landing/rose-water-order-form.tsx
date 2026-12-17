"use client";

import { useState } from "react";
import { api, ApiError } from "@/lib/api";

const PRODUCT = "biofert-ma-al-ward";
const PRICE = 400;

const CITIES = [
  "الدار البيضاء", "الرباط", "مراكش", "فاس", "طنجة", "أكادير", "مكناس", "وجدة", "القنيطرة", "تطوان",
  "سلا", "تمارة", "المحمدية", "الجديدة", "آسفي", "بني ملال", "خريبكة", "الناظور", "العيون", "سطات",
];

interface OrderEcho { id: number; quantity: number; total: number }

/** UTM / click ids of the ad that brought the visitor, kept with the order. */
function readTracking(): Record<string, string> {
  const out: Record<string, string> = {};
  try {
    const params = new URLSearchParams(window.location.search);
    for (const key of ["utm_source", "utm_medium", "utm_campaign", "utm_content", "utm_term", "fbclid", "gclid", "ttclid"]) {
      const v = params.get(key);
      if (v) out[key] = v.slice(0, 300);
    }
    if (document.referrer) out.referrer = document.referrer.slice(0, 300);
  } catch { /* ignore */ }
  return out;
}

export function RoseWaterOrderForm() {
  const [name, setName] = useState("");
  const [phone, setPhone] = useState("");
  const [city, setCity] = useState("");
  const [quantity, setQuantity] = useState(1);
  const [website, setWebsite] = useState("");
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [done, setDone] = useState<OrderEcho | null>(null);

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    const next: Record<string, string> = {};
    if (name.trim().length < 2) next.full_name = "دخل سميتك";
    const digits = phone.replace(/[^\d+]/g, "");
    if (!/^(?:0[5-7]\d{8}|\+?212[5-7]\d{8}|\+[1-9]\d{6,14})$/.test(digits)) next.phone = "دخل رقم الهاتف صحيح (مثال: 0612345678)";
    if (city.trim().length < 2) next.city = "دخل المدينة ديالك";
    setErrors(next);
    if (Object.keys(next).length) return;

    setBusy(true);
    try {
      const res = await api.post<OrderEcho>("/api/v1/shop/orders", {
        product: PRODUCT, full_name: name.trim(), phone: digits, city: city.trim(), quantity, website, tracking: readTracking(),
      });
      setDone(res);
      window.scrollTo({ top: document.getElementById("commander")?.offsetTop ?? 0, behavior: "smooth" });
    } catch (err) {
      if (err instanceof ApiError && err.status === 422) {
        setErrors({
          full_name: err.fieldError("full_name") ? "دخل سميتك" : "",
          phone: err.fieldError("phone") ? "رقم الهاتف ماشي صحيح" : "",
          city: err.fieldError("city") ? "دخل المدينة ديالك" : "",
        });
      } else if (err instanceof ApiError && err.status === 429) {
        setErrors({ form: "تسنى شوية وعاود جرب." });
      } else {
        setErrors({ form: "وقع مشكل فالاتصال، عاود جرب." });
      }
    } finally {
      setBusy(false);
    }
  };

  if (done) {
    return (
      <div className="rounded-3xl bg-white p-7 text-center shadow-[0_20px_60px_-20px_rgba(194,36,90,0.35)]">
        <div className="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-[#e8f7ee] text-3xl text-[#16a34a]">✓</div>
        <h3 className="text-2xl font-extrabold text-[#0d2b5e]">شكراً، توصلنا بالطلب ديالك!</h3>
        <p className="mt-3 leading-8 text-[#4b5563]">
          طلبك رقم <b>#{done.id}</b> : {done.quantity} × ماء الورد، المجموع <b>{done.total} درهم</b>.
          <br />غادي نتاصلو بيك فالهاتف باش نأكدو معاك الطلب. الخلاص عند الاستلام.
        </p>
      </div>
    );
  }

  const field = "w-full rounded-2xl border border-[#f1d3dd] bg-[#fffafc] px-4 py-3.5 text-base text-[#111827] outline-none transition focus:border-[#e3366f] focus:ring-4 focus:ring-[#e3366f]/15";

  return (
    <form onSubmit={submit} noValidate className="rounded-3xl bg-white p-6 shadow-[0_20px_60px_-20px_rgba(194,36,90,0.35)] sm:p-8">
      <h3 className="text-center text-2xl font-extrabold text-[#0d2b5e]">اطلب دابا</h3>
      <p className="mt-1 text-center text-sm text-[#6b7280]">عمر المعلومات ديالك وغادي نتاصلو بيك نأكدو</p>

      <div className="mt-6 space-y-4">
        <label className="block">
          <span className="mb-1.5 block text-sm font-bold text-[#374151]">الاسم الكامل</span>
          <input className={field} value={name} onChange={(e) => setName(e.target.value)} autoComplete="name" placeholder="مثال: فاطمة الزهراء" />
          {errors.full_name && <span className="mt-1 block text-sm text-[#dc2626]">{errors.full_name}</span>}
        </label>
        <label className="block">
          <span className="mb-1.5 block text-sm font-bold text-[#374151]">رقم الهاتف</span>
          <input className={field} value={phone} onChange={(e) => setPhone(e.target.value)} type="tel" inputMode="tel" autoComplete="tel" dir="ltr" placeholder="06 12 34 56 78" style={{ textAlign: "right" }} />
          {errors.phone && <span className="mt-1 block text-sm text-[#dc2626]">{errors.phone}</span>}
        </label>
        <label className="block">
          <span className="mb-1.5 block text-sm font-bold text-[#374151]">المدينة</span>
          <input className={field} value={city} onChange={(e) => setCity(e.target.value)} list="rw-cities" autoComplete="address-level2" placeholder="المدينة ديالك" />
          <datalist id="rw-cities">{CITIES.map((c) => <option key={c} value={c} />)}</datalist>
          {errors.city && <span className="mt-1 block text-sm text-[#dc2626]">{errors.city}</span>}
        </label>
        <div>
          <span className="mb-1.5 block text-sm font-bold text-[#374151]">الكمية</span>
          <div className="flex items-center justify-between rounded-2xl border border-[#f1d3dd] bg-[#fffafc] p-2">
            <button type="button" aria-label="زيد" onClick={() => setQuantity((q) => Math.min(10, q + 1))} className="h-11 w-11 rounded-xl bg-[#e3366f] text-2xl font-bold text-white">+</button>
            <span className="text-xl font-extrabold text-[#0d2b5e]">{quantity}</span>
            <button type="button" aria-label="نقص" onClick={() => setQuantity((q) => Math.max(1, q - 1))} className="h-11 w-11 rounded-xl bg-[#fde2ea] text-2xl font-bold text-[#c2245a]">−</button>
          </div>
        </div>
        {/* honeypot */}
        <input tabIndex={-1} autoComplete="off" value={website} onChange={(e) => setWebsite(e.target.value)} className="hidden" aria-hidden="true" name="website" />
      </div>

      <div className="mt-6 flex items-center justify-between rounded-2xl bg-[#fff1f5] px-4 py-3">
        <span className="font-bold text-[#374151]">المجموع</span>
        <span className="text-2xl font-extrabold text-[#c2245a]">{PRICE * quantity} درهم</span>
      </div>

      {errors.form && <p className="mt-3 text-center text-sm text-[#dc2626]">{errors.form}</p>}

      <button type="submit" disabled={busy} className="mt-5 w-full rounded-2xl bg-gradient-to-l from-[#e3366f] to-[#c2245a] py-4 text-lg font-extrabold text-white shadow-lg shadow-[#e3366f]/30 transition active:scale-[0.98] disabled:opacity-60">
        {busy ? "كنصيفطو الطلب…" : "أكد الطلب — الدفع عند الاستلام"}
      </button>
      <p className="mt-3 text-center text-xs text-[#6b7280]">🔒 ما كتخلص والو دابا، كتخلص غير ملي توصلك القنينة</p>
    </form>
  );
}
