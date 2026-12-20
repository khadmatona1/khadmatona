import { useTranslations } from "next-intl";
import { Card } from "@/components/ui/card";

/**
 * Approximate location (neighbourhood + city, never the street address) on a
 * Google Maps embed - no API key, nothing loads until it scrolls into view.
 */
export function PropertyMap({ district, city }: { district: string | null; city: string | null }) {
  const t = useTranslations("PropertyExtras");
  const place = [district, city].filter(Boolean).join(", ");
  if (!place) return null;
  const src = `https://www.google.com/maps?q=${encodeURIComponent(`${place}, Maroc`)}&z=14&output=embed`;
  return (
    <Card radius="md">
      <p className="mb-1 text-[0.7rem] font-bold tracking-wide text-text-muted uppercase">{t("location")}</p>
      <p className="mb-3 text-sm text-text-muted">{t("approxLocation", { place })}</p>
      <div className="aspect-[16/9] overflow-hidden rounded-xl border border-border">
        <iframe src={src} title={t("approxLocation", { place })} loading="lazy" referrerPolicy="no-referrer-when-downgrade" className="h-full w-full border-0" />
      </div>
    </Card>
  );
}
