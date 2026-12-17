import type { Metadata } from "next";
import Image from "next/image";
import { RoseWaterBottle } from "@/components/landing/rose-water-bottle";
import { StickyOrderCta } from "@/components/landing/sticky-order-cta";
import { RoseWaterOrderForm } from "@/components/landing/rose-water-order-form";

// Ads landing page: static (no data fetching), no site header/footer, one
// small client island (the order form). Orders land in the CRM
// (/dashboard/shop/orders) through POST /api/v1/shop/orders.
export const dynamic = "force-static";

export const metadata: Metadata = {
  title: { absolute: "ماء الورد BIOFERT — 400 درهم، الدفع عند الاستلام" },
  description: "ماء الورد الطبيعي من BIOFERT فقنينة ديال الجاج. 400 درهم، التوصيل لجميع المدن والدفع عند الاستلام.",
  robots: { index: false, follow: false },
  openGraph: {
    title: "ماء الورد BIOFERT — 400 درهم",
    description: "الدفع عند الاستلام · التوصيل لجميع مدن المغرب",
    images: ["/landing/biofert/logo.webp"],
  },
};

const BENEFITS = [
  { icon: "🌹", title: "طبيعي 100%", text: "ماء الورد المقطر، بلا ريحة صناعية." },
  { icon: "💧", title: "كينعش البشرة", text: "كيعطي للوجه نضارة وإحساس بالانتعاش." },
  { icon: "✨", title: "تونيك يومي", text: "كينقي البشرة من بعد الغسيل وكيحضرها للكريم." },
  { icon: "🫙", title: "قنينة ديال الجاج", text: "كتحافظ على الجودة والريحة ديال الورد." },
];

const STEPS = [
  { n: "1", title: "عمر الفورم", text: "الاسم، الهاتف، المدينة والكمية." },
  { n: "2", title: "كنعيطو ليك", text: "كنأكدو معاك الطلب والعنوان." },
  { n: "3", title: "كتوصلك وكتخلص", text: "الخلاص عند الاستلام، فيد الموزع." },
];

export default function RoseWaterLanding() {
  return (
    <div dir="rtl" lang="ar" className="min-h-screen bg-[#fff7f9] text-[#1f2937]" style={{ fontFamily: "var(--font-arabic), Cairo, system-ui, sans-serif" }}>
      {/* top bar */}
      <header className="sticky top-0 z-30 border-b border-[#f6d9e2] bg-white/90 backdrop-blur">
        <div className="mx-auto flex max-w-5xl items-center justify-between px-4 py-2.5">
          <Image src="/landing/biofert/logo.webp" alt="BIOFERT" width={46} height={48} priority />
          <span className="rounded-full bg-[#e8f7ee] px-3 py-1.5 text-xs font-bold text-[#126b34]">🚚 الدفع عند الاستلام</span>
        </div>
      </header>

      {/* hero */}
      <section className="relative overflow-hidden">
        <div className="pointer-events-none absolute -top-24 left-1/2 h-[420px] w-[420px] -translate-x-1/2 rounded-full bg-[#fbd3df] opacity-60 blur-3xl" />
        <div className="relative mx-auto grid max-w-5xl items-center gap-6 px-5 pb-10 pt-5 md:grid-cols-2 md:pt-14">
          <div className="text-center md:text-right">
            <span className="inline-block rounded-full bg-white px-3 py-1 text-xs font-bold tracking-wide text-[#c2245a] shadow-sm">BIOFERT · منتوج طبيعي</span>
            <h1 className="mt-4 text-4xl font-extrabold leading-tight text-[#0d2b5e] md:text-5xl">
              ماء الورد <span className="text-[#e3366f]">الطبيعي</span>
            </h1>
            <p className="mt-4 text-lg leading-8 text-[#4b5563]">
              قنينة ديال الجاج فيها ماء الورد الصافي، باش تنعشي بشرتك كل نهار.
            </p>
            <div className="mt-6 flex items-end justify-center gap-3 md:justify-start">
              <span className="text-5xl font-extrabold text-[#c2245a]">400</span>
              <span className="mb-1.5 text-xl font-bold text-[#c2245a]">درهم</span>
            </div>
            <a href="#commander" className="mt-6 inline-block w-full rounded-2xl bg-gradient-to-l from-[#e3366f] to-[#c2245a] px-10 py-4 text-center text-lg font-extrabold text-white shadow-lg shadow-[#e3366f]/30 md:w-auto">
              اطلب دابا
            </a>
            <p className="mt-3 text-sm text-[#6b7280]">✅ الدفع عند الاستلام · 🚚 التوصيل لجميع مدن المغرب</p>
          </div>
          <div className="order-first md:order-none">
            <RoseWaterBottle className="mx-auto h-[270px] w-auto drop-shadow-xl md:h-[440px]" />
          </div>
        </div>
      </section>

      {/* trust strip */}
      <section className="bg-[#0d2b5e] text-white">
        <div className="mx-auto grid max-w-5xl grid-cols-3 gap-2 px-4 py-4 text-center text-sm font-bold">
          <div>💵<br />الخلاص عند الاستلام</div>
          <div>🚚<br />التوصيل لكل المدن</div>
          <div>📞<br />كنأكدو معاك فالهاتف</div>
        </div>
      </section>

      {/* benefits */}
      <section className="mx-auto max-w-5xl px-5 py-12">
        <h2 className="text-center text-3xl font-extrabold text-[#0d2b5e]">علاش ماء الورد ديال BIOFERT؟</h2>
        <div className="mt-8 grid grid-cols-2 gap-4 md:grid-cols-4">
          {BENEFITS.map((b) => (
            <div key={b.title} className="rounded-3xl bg-white p-5 text-center shadow-sm ring-1 ring-[#f6d9e2]">
              <div className="text-3xl">{b.icon}</div>
              <h3 className="mt-2 font-extrabold text-[#c2245a]">{b.title}</h3>
              <p className="mt-1 text-sm leading-6 text-[#4b5563]">{b.text}</p>
            </div>
          ))}
        </div>
      </section>

      {/* how to order */}
      <section className="bg-white">
        <div className="mx-auto max-w-5xl px-5 py-12">
          <h2 className="text-center text-3xl font-extrabold text-[#0d2b5e]">كيفاش تطلب؟</h2>
          <div className="mt-8 grid gap-4 md:grid-cols-3">
            {STEPS.map((s) => (
              <div key={s.n} className="flex items-center gap-4 rounded-3xl bg-[#fff7f9] p-5">
                <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-[#e3366f] text-xl font-extrabold text-white">{s.n}</span>
                <div>
                  <h3 className="font-extrabold text-[#0d2b5e]">{s.title}</h3>
                  <p className="text-sm text-[#4b5563]">{s.text}</p>
                </div>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* order form */}
      <section id="commander" className="scroll-mt-16 px-5 py-12">
        <div className="mx-auto grid max-w-5xl items-center gap-8 md:grid-cols-2">
          <div className="hidden text-center md:block">
            <RoseWaterBottle className="mx-auto h-[380px] w-auto" />
            <p className="mt-2 text-lg font-extrabold text-[#0d2b5e]">ماء الورد BIOFERT · <span className="text-[#c2245a]">400 درهم</span></p>
          </div>
          <RoseWaterOrderForm />
        </div>
      </section>

      <footer className="border-t border-[#f6d9e2] bg-white py-6 text-center text-xs text-[#6b7280]">
        <Image src="/landing/biofert/logo.webp" alt="BIOFERT" width={38} height={40} className="mx-auto mb-2" />
        © BIOFERT · الدفع عند الاستلام
      </footer>

      {/* mobile sticky CTA */}
      <StickyOrderCta label="اطلب دابا — 400 درهم" />
      <div className="h-20 md:hidden" />
    </div>
  );
}
