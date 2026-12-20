import Link from "next/link";
import { notFound } from "next/navigation";
import type { Metadata } from "next";
import type { ReactNode } from "react";
import { getTranslations } from "next-intl/server";
import { useLocale, useTranslations } from "next-intl";
import { Bath, BedDouble, MapPin } from "lucide-react";
import { PropertyViewPixel } from "@/components/analytics/property-view-pixel";
import { LoanSimulator } from "@/components/properties/loan-simulator";
import { PropertyMap } from "@/components/properties/property-map";
import { PropertyVideo } from "@/components/properties/property-video";
import { SimilarProperties } from "@/components/properties/similar-properties";
import { PropertyInquiry } from "@/components/properties/property-inquiry";
import { PropertyPrice } from "@/components/properties/property-price";
import { PropertyWhatsAppButton } from "@/components/properties/property-whatsapp-button";
import { PropertyGallery } from "@/components/properties/property-gallery";
import { PropertyStatusBadge } from "@/components/properties/status-badge";
import { Badge } from "@/components/ui/badge";
import { Card } from "@/components/ui/card";
import { ApiError } from "@/lib/api";
import { getProperty } from "@/lib/properties";
import { excerpt, pageOpenGraph, shareImage, SITE_NAME, SITE_URL } from "@/lib/site";
import { JsonLd } from "@/components/seo/json-ld";

export const revalidate = 60;

async function loadProperty(id: string) {
  try {
    return await getProperty(id);
  } catch (caught) {
    if (caught instanceof ApiError && caught.status === 404) {
      notFound();
    }
    throw caught;
  }
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ id: string }>;
}): Promise<Metadata> {
  const { id } = await params;
  const property = await loadProperty(id);
  const propertyType = await getTranslations("PropertyType");
  const detail = await getTranslations("PropertyDetail");

  const summary = [
    propertyType(property.type),
    property.district_name ? `${property.district_name}, ${property.city_name}` : property.city_name,
    property.surface > 0 ? `${property.surface} m²` : null,
    property.bedrooms > 0 ? `${property.bedrooms} ${detail("bedrooms")}` : null,
    property.bathrooms > 0 ? `${property.bathrooms} ${detail("bathrooms")}` : null,
  ].filter(Boolean).join(" · ");
  const description = [summary, excerpt(property.description, 110)].filter(Boolean).join(" - ");
  const image = shareImage(property.cover_image ?? property.images[0]?.url);

  return {
    title: property.title,
    description,
    alternates: { canonical: `/properties/${property.id}` },
    openGraph: pageOpenGraph(`/properties/${property.id}`, {
      title: property.title,
      description,
      images: [{ url: image, width: 1200, height: 630, alt: property.title }],
    }),
    twitter: { card: "summary_large_image", title: property.title, description, images: [image] },
  };
}

const SCHEMA_TYPE: Record<string, string> = {
  appartement: "Apartment", villa: "SingleFamilyResidence", riad: "House", maison: "House",
  terrain: "Landform", bureau: "Place", local: "Place",
};

/** schema.org listing + breadcrumbs, so Google shows price, rooms and the path. */
function propertyJsonLd(property: Awaited<ReturnType<typeof loadProperty>>) {
  const url = `${SITE_URL}/properties/${property.id}`;
  const images = [property.cover_image, ...property.images.map((image) => image.url)].filter((value, index, all): value is string => !!value && all.indexOf(value) === index);
  return [
    {
      "@context": "https://schema.org",
      "@type": "RealEstateListing",
      name: property.title,
      url,
      description: excerpt(property.description, 500),
      image: images.slice(0, 10),
      datePosted: property.created_at,
      offers: property.price > 0 ? {
        "@type": "Offer",
        price: property.price,
        priceCurrency: "MAD",
        businessFunction: property.transaction_type === "rent" ? "http://purl.org/goodrelations/v1#LeaseOut" : "http://purl.org/goodrelations/v1#Sell",
        availability: property.status === "disponible" ? "https://schema.org/InStock" : "https://schema.org/SoldOut",
        seller: { "@type": "RealEstateAgent", name: SITE_NAME, url: SITE_URL },
      } : undefined,
      about: {
        "@type": SCHEMA_TYPE[property.type] ?? "Place",
        name: property.title,
        numberOfRooms: property.bedrooms > 0 ? property.bedrooms : undefined,
        numberOfBathroomsTotal: property.bathrooms > 0 ? property.bathrooms : undefined,
        floorSize: property.surface > 0 ? { "@type": "QuantitativeValue", value: property.surface, unitCode: "MTK" } : undefined,
        address: {
          "@type": "PostalAddress",
          addressLocality: property.city_name ?? undefined,
          addressRegion: property.district_name ?? undefined,
          addressCountry: "MA",
        },
      },
    },
    {
      "@context": "https://schema.org",
      "@type": "BreadcrumbList",
      itemListElement: [
        { "@type": "ListItem", position: 1, name: "Accueil", item: SITE_URL },
        { "@type": "ListItem", position: 2, name: "Biens", item: `${SITE_URL}/properties` },
        { "@type": "ListItem", position: 3, name: property.title, item: url },
      ],
    },
  ];
}

export default async function PropertyDetailPage({
  params,
  searchParams,
}: {
  params: Promise<{ id: string }>;
  searchParams: Promise<{ stay?: string }>;
}) {
  const { id } = await params;
  const property = await loadProperty(id);
  const stay = (await searchParams).stay === "1";

  return <PropertyDetailContent property={property} stay={stay} />;
}

function PropertyDetailContent({
  property,
  stay,
}: {
  property: Awaited<ReturnType<typeof loadProperty>>;
  stay: boolean;
}) {
  const t = useTranslations("PropertyDetail");
  const locale = useLocale();
  const dateFormatter = new Intl.DateTimeFormat(locale, {
    year: "numeric",
    month: "long",
    day: "numeric",
  });
  const propertyType = useTranslations("PropertyType");
  const booking = useTranslations("Booking");

  return (
    <div className="mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8">
      <JsonLd data={propertyJsonLd(property)} />
      <PropertyViewPixel id={property.id} title={property.title} price={property.price} />
      <Link
        href={stay ? "/reserver" : "/properties"}
        className="text-sm font-semibold text-gold-primary hover:underline"
      >
        {stay ? booking("chooseTitle") : t("backToList")}
      </Link>

      <div className="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div className="min-w-0">
          <h1 className="text-balance font-display text-3xl font-semibold text-text sm:text-4xl">
            {property.title}
          </h1>
          <div className="mt-2 flex flex-wrap items-center gap-2">
            <PropertyStatusBadge status={property.status} />
            <Badge tone="neutral">{propertyType(property.type)}</Badge>
          </div>
        </div>
        {stay ? (
          <p className="max-w-xs text-sm text-text-muted">
            {booking("priceOnRequest")}
          </p>
        ) : (
          <p
            className="font-mono text-2xl font-semibold tabular-nums text-text"
            dir="ltr"
          >
            <PropertyPrice property={property} />
          </p>
        )}
      </div>

      {stay && (
        <div className="mt-8">
          <PropertyGallery
            images={property.images}
            title={property.title}
            noImageLabel={t("noImage")}
            previousImageLabel={t("previousImage")}
            nextImageLabel={t("nextImage")}
            landscape
          />
        </div>
      )}

      <div className="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1.35fr)_minmax(360px,1fr)]">
        <div className="flex flex-col gap-6 min-w-0">
          {!stay && (
            <PropertyGallery
              images={property.images}
              title={property.title}
              noImageLabel={t("noImage")}
              previousImageLabel={t("previousImage")}
              nextImageLabel={t("nextImage")}
            />
          )}

          {stay ? (
            <div className="divide-y divide-border border-y border-border">
              <dl className="flex flex-wrap gap-x-6 gap-y-4 py-6 text-sm text-text">
                <StaySpec
                  icon={<BedDouble size={20} />}
                  label={t("bedrooms")}
                  value={String(property.bedrooms)}
                />
                <StaySpec
                  icon={<Bath size={20} />}
                  label={t("bathrooms")}
                  value={String(property.bathrooms)}
                />
                <StaySpec
                  icon={<MapPin size={20} />}
                  label={t("city")}
                  value={
                    property.district_name
                      ? `${property.district_name}, ${property.city_name}`
                      : (property.city_name ?? "—")
                  }
                />
              </dl>
              <section className="py-7">
                <h2 className="font-display text-2xl font-semibold text-text">
                  {t("description")}
                </h2>
                <p className="mt-4 whitespace-pre-line text-base leading-7 text-text">
                  {property.description ?? t("noDescription")}
                </p>
                <p className="mt-5 flex items-center gap-2 text-sm text-text-muted">
                  <MapPin size={16} aria-hidden="true" />
                  {property.address}
                </p>
              </section>
            </div>
          ) : (
            <>
              <Card radius="md">
                <p className="mb-4 text-[0.7rem] font-bold tracking-wide text-text-muted uppercase">
                  {t("features")}
                </p>
                <dl className="grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                  <Spec
                    label={t("bedrooms")}
                    value={property.bedrooms > 0 ? String(property.bedrooms) : "—"}
                  />
                  <Spec
                    label={t("bathrooms")}
                    value={property.bathrooms > 0 ? String(property.bathrooms) : "—"}
                  />
                  <Spec label={t("surface")} value={property.surface > 0 ? `${property.surface} m²` : "—"} />
                  <Spec
                    label={t("city")}
                    value={
                      property.district_name
                        ? `${property.district_name}, ${property.city_name}`
                        : (property.city_name ?? "—")
                    }
                  />
                </dl>
              </Card>

              <Card radius="md">
                <p className="mb-2 text-[0.7rem] font-bold tracking-wide text-text-muted uppercase">
                  {t("description")}
                </p>
                <p className="whitespace-pre-line text-base leading-relaxed text-text">
                  {property.description ?? t("noDescription")}
                </p>
                <p className="mt-4 text-[0.8rem] text-text-muted">
                  {t("addressPublished", {
                    address: property.address,
                    date: dateFormatter.format(new Date(property.created_at)),
                  })}
                </p>
              </Card>

              {property.video_url && <PropertyVideo url={property.video_url} title={property.title} />}
              {property.transaction_type !== "rent" && property.price > 0 && <LoanSimulator price={property.price} />}
              <PropertyMap district={property.district_name} city={property.city_name} />
            </>
          )}
          {stay && property.video_url && <PropertyVideo url={property.video_url} title={property.title} />}
        </div>

        <div className="space-y-6 lg:sticky lg:top-28 lg:self-start">
          <PropertyWhatsAppButton id={property.id} title={property.title} />
          <PropertyInquiry
            propertyId={property.id}
            title={property.title}
            stay={stay}
            available={property.status === "disponible"}
          />
        </div>
      </div>
      {!stay && <SimilarProperties property={property} />}
    </div>
  );
}

function Spec({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <dt className="text-[0.72rem] text-text-muted uppercase">{label}</dt>
      <dd className="mt-0.5 font-semibold text-text">{value}</dd>
    </div>
  );
}

function StaySpec({
  icon,
  label,
  value,
}: {
  icon: ReactNode;
  label: string;
  value: string;
}) {
  return (
    <div className="flex min-w-36 items-center gap-3">
      <span className="text-text" aria-hidden="true">
        {icon}
      </span>
      <div>
        <dt className="font-semibold text-text">{value}</dt>
        <dd className="text-xs text-text-muted">{label}</dd>
      </div>
    </div>
  );
}
