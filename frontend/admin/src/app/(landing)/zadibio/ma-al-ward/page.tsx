import type { Metadata } from "next";
import Image from "next/image";
import { RoseWaterOrderForm } from "@/components/landing/rose-water-order-form";
import { StickyOrderCta } from "@/components/landing/sticky-order-cta";

// Ads landing page: static (no data fetching), no site header/footer, one
// small client island (the order form). Orders land in the CRM
// (/dashboard/shop/orders) through POST /api/v1/shop/orders.
export const dynamic = "force-static";

export const metadata: Metadata = {
  title: { absolute: "ماء الورد ZADIBIO قلعة مكونة — 400 درهم، الدفع عند الاستلام" },
  description: "ماء الورد الطبيعي ديال قلعة مكونة من تعاونية ZADIBIO. 400 درهم، التوصيل لجميع المدن والدفع عند الاستلام.",
  robots: { index: false, follow: false },
  openGraph: {
    title: "ماء الورد ZADIBIO — 400 درهم",
    description: "من ورد قلعة مكونة · الدفع عند الاستلام · التوصيل لجميع مدن المغرب",
    images: ["/landing/zadibio/bouteille.webp"],
  },
};

const BENEFITS = [
  { icon: "🌹", title: "طبيعي 100%", text: "ماء الورد المقطر من ورد قلعة مكونة، بلا ريحة صناعية." },
  { icon: "💧", title: "كينعش البشرة", text: "كيعطي للوجه نضارة وإحساس بالانتعاش." },
  { icon: "✨", title: "تونيك يومي", text: "كينقي البشرة من بعد الغسيل وكيحضرها للكريم." },
  { icon: "🫙", title: "قنينة ديال الجاج", text: "كتحافظ على الجودة والريحة ديال الورد." },
];

const STEPS = [
  { n: "1", title: "عمر الفورم", text: "الاسم، الهاتف، المدينة والكمية." },
  { n: "2", title: "كنعيطو ليك", text: "كنأكدو معاك الطلب والعنوان." },
  { n: "3", title: "كتوصلك وكتخلص", text: "الخلاص عند الاستلام، فيد الموزع." },
];

const GREEN = "#1F3D2B";

export default function RoseWaterLanding() {
  return (
    <div dir="rtl" lang="ar" className="min-h-screen bg-[#FBF7EF] text-[#1f2937]" style={{ fontFamily: "var(--font-arabic), Cairo, system-ui, sans-serif" }}>
      {/* top bar */}
      <header className="sticky top-0 z-30 border-b border-[#EADFC8] bg-[#FBF7EF]/95 backdrop-blur">
        <div className="mx-auto flex max-w-5xl items-center justify-between px-4 py-2">
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img src="/landing/zadibio/logo.svg" alt="ZADIBIO Coopérative" width={132} height={38} />
          <span className="rounded-full bg-[#E7EFE3] px-3 py-1.5 text-xs font-bold text-[#1F5133]">🚚 الدفع عند الاستلام</span>
        </div>
      </header>

      {/* hero: the real bottle on its black backdrop */}
      <section className="bg-black text-white">
        <div className="mx-auto grid max-w-5xl items-center gap-2 px-5 pb-10 md:grid-cols-2 md:gap-8 md:py-10">
          <div className="order-last text-center md:order-none md:text-right">
            <span className="inline-block rounded-full border border-[#C9A24D]/60 px-3 py-1 text-xs font-bold tracking-wide text-[#E6C878]">ZADIBIO · قلعة مكونة</span>
            <h1 className="mt-4 text-4xl font-extrabold leading-tight md:text-5xl">
              ماء الورد <span className="text-[#F2A7BE]">الطبيعي</span>
            </h1>
            <p className="mt-4 text-lg leading-8 text-white/80">
              مقطر من ورد قلعة مكونة، فقنينة ديال الجاج. نضارة وانتعاش لبشرتك كل نهار.
            </p>
            <div className="mt-6 flex items-end justify-center gap-3 md:justify-start">
              <span className="text-5xl font-extrabold text-[#E6C878]">400</span>
              <span className="mb-1.5 text-xl font-bold text-[#E6C878]">درهم</span>
            </div>
            <a href="#commander" className="mt-6 inline-block w-full rounded-2xl bg-gradient-to-l from-[#E6C878] to-[#C9A24D] px-10 py-4 text-center text-lg font-extrabold text-[#1F3D2B] shadow-lg shadow-[#C9A24D]/25 md:w-auto">
              اطلب دابا
            </a>
            <p className="mt-3 text-sm text-white/70">✅ الدفع عند الاستلام · 🚚 التوصيل لجميع مدن المغرب</p>
          </div>
          <Image src="/landing/zadibio/bouteille.webp" alt="قنينة ماء الورد ZADIBIO" width={640} height={960} priority sizes="(min-width: 768px) 420px, 70vw" className="mx-auto h-auto w-[70%] max-w-[420px] md:w-full" />
        </div>
      </section>

      {/* trust strip */}
      <section style={{ background: GREEN }} className="text-white">
        <div className="mx-auto grid max-w-5xl grid-cols-3 gap-2 px-4 py-4 text-center text-sm font-bold">
          <div>💵<br />الخلاص عند الاستلام</div>
          <div>🚚<br />التوصيل لكل المدن</div>
          <div>📞<br />كنأكدو معاك فالهاتف</div>
        </div>
      </section>

      {/* origin */}
      <section className="mx-auto max-w-5xl px-5 py-12">
        <div className="grid items-center gap-8 md:grid-cols-2">
          <Image src="/landing/zadibio/recolte.webp" alt="حصاد الورد فقلعة مكونة" width={1200} height={800} loading="lazy" sizes="(min-width: 768px) 480px, 92vw" className="h-auto w-full rounded-3xl shadow-xl" />
          <div className="text-center md:text-right">
            <h2 className="text-3xl font-extrabold" style={{ color: GREEN }}>من حقول قلعة مكونة ليدك</h2>
            <p className="mt-4 text-lg leading-8 text-[#4b5563]">
              النساء ديال تعاونية ZADIBIO كيجمعو الورد بيديهم فوقت الحصاد، ومن بعد كيتقطر باش يعطينا ماء ورد صافي بريحتو الطبيعية.
            </p>
            <p className="mt-3 font-bold text-[#8A7A55]">De notre terre à votre bien-être</p>
          </div>
        </div>
      </section>

      {/* benefits */}
      <section className="bg-white">
        <div className="mx-auto max-w-5xl px-5 py-12">
          <h2 className="text-center text-3xl font-extrabold" style={{ color: GREEN }}>علاش ماء الورد ديال ZADIBIO؟</h2>
          <div className="mt-8 grid grid-cols-2 gap-4 md:grid-cols-4">
            {BENEFITS.map((b) => (
              <div key={b.title} className="rounded-3xl bg-[#FBF7EF] p-5 text-center ring-1 ring-[#EADFC8]">
                <div className="text-3xl">{b.icon}</div>
                <h3 className="mt-2 font-extrabold text-[#2E6B45]">{b.title}</h3>
                <p className="mt-1 text-sm leading-6 text-[#4b5563]">{b.text}</p>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* how to order */}
      <section className="mx-auto max-w-5xl px-5 py-12">
        <h2 className="text-center text-3xl font-extrabold" style={{ color: GREEN }}>كيفاش تطلب؟</h2>
        <div className="mt-8 grid gap-4 md:grid-cols-3">
          {STEPS.map((s) => (
            <div key={s.n} className="flex items-center gap-4 rounded-3xl bg-white p-5 ring-1 ring-[#EADFC8]">
              <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-[#2E6B45] text-xl font-extrabold text-white">{s.n}</span>
              <div>
                <h3 className="font-extrabold" style={{ color: GREEN }}>{s.title}</h3>
                <p className="text-sm text-[#4b5563]">{s.text}</p>
              </div>
            </div>
          ))}
        </div>
      </section>

      {/* order form */}
      <section id="commander" className="scroll-mt-16 bg-[#F3ECDD] px-5 py-12">
        <div className="mx-auto grid max-w-5xl items-center gap-8 md:grid-cols-2">
          <div className="hidden text-center md:block">
            <Image src="/landing/zadibio/bouteille.webp" alt="" width={640} height={960} loading="lazy" sizes="360px" className="mx-auto h-auto w-[300px] rounded-3xl" />
            <p className="mt-3 text-lg font-extrabold" style={{ color: GREEN }}>ماء الورد ZADIBIO · <span className="text-[#2E6B45]">400 درهم</span></p>
          </div>
          <RoseWaterOrderForm />
        </div>
      </section>

      <footer className="border-t border-[#EADFC8] bg-[#FBF7EF] py-6 text-center text-xs text-[#6b7280]">
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img src="/landing/zadibio/logo.svg" alt="ZADIBIO" width={110} height={32} className="mx-auto mb-2" />
        © ZADIBIO Coopérative · قلعة مكونة · الدفع عند الاستلام
      </footer>

      <StickyOrderCta label="اطلب دابا — 400 درهم" />
      <div className="h-20 md:hidden" />
    </div>
  );
}
