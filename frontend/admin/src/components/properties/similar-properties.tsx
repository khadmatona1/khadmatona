import { getTranslations } from "next-intl/server";
import { PropertyCard } from "@/components/properties/property-card";
import { listProperties } from "@/lib/properties";
import type { Property } from "@/types/property";

/** Up to 3 other listings of the same kind, city and deal (falls back to same city). */
export async function SimilarProperties({ property }: { property: Property }) {
  const t = await getTranslations("PropertyExtras");
  let similar: Property[] = [];
  try {
    const base = { perPage: 6, sort: "-created_at", cityId: property.city_id, status: "disponible" as const, transactionType: property.transaction_type ?? undefined };
    similar = (await listProperties({ ...base, type: property.type })).properties.filter((p) => p.id !== property.id);
    if (similar.length < 3) {
      const more = (await listProperties(base)).properties.filter((p) => p.id !== property.id && !similar.some((s) => s.id === p.id));
      similar = [...similar, ...more];
    }
  } catch {
    return null;
  }
  if (similar.length === 0) return null;
  return (
    <section className="mt-14">
      <h2 className="mb-5 font-display text-2xl font-semibold text-text">{t("similar")}</h2>
      <div className="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
        {similar.slice(0, 3).map((item) => (
          <PropertyCard key={item.id} property={item} />
        ))}
      </div>
    </section>
  );
}
