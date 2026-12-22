import type { ReactNode } from "react";
import { displayDay, displayMoney, type StayContractLabels } from "@/components/rental/stay-contract-copy";
import { MOROCCO_TZ } from "@/lib/morocco-time";
import type { StayContractData } from "@/types/stay-contract";

/** The signed document, on paper colors whatever the theme: read on screen and printed by the guest and the team. */
export function StayContractDocument({ contract, labels: t, rtl }: { contract: StayContractData; labels: StayContractLabels; rtl: boolean }) {
  const signed = contract.contract;
  if (!signed) return null;
  const registration = contract.kind === "registration";
  const { agency, stay, guest } = contract;

  return (
    <article dir={rtl ? "rtl" : "ltr"} className="contract-print rounded-2xl border border-[#E1E4E0] bg-white p-5 text-[13px] leading-relaxed text-[#101412] shadow-sm sm:p-9">
      <div className="contract-sheet">
        <header className="flex flex-wrap items-start justify-between gap-4 border-b-2 border-[#B8892B] pb-4">
          <div>
            <p className="text-base font-bold tracking-wide">{agency.name}</p>
            <p className="text-[11px] text-[#4F5A53]">{agency.address}</p>
            <p className="text-[11px] text-[#4F5A53]" dir="ltr">
              {[agency.rc && `RC ${agency.rc}`, agency.ice && `ICE ${agency.ice}`, agency.phone && `Tél ${agency.phone}`].filter(Boolean).join(" · ")}
            </p>
          </div>
          <p className="text-[11px] text-[#4F5A53]">{t.reference} : <span dir="ltr" className="break-all font-semibold text-[#101412]">{contract.reference}</span></p>
        </header>
        <h2 className="my-5 text-center text-lg font-bold">{registration ? t.registrationDocumentTitle : t.documentTitle}</h2>

        <div className="grid gap-x-8 gap-y-1 sm:grid-cols-2 print:grid-cols-2">
          <Row label={t.name} value={signed.full_name} />
          <Row label={t.sex} value={signed.sex && (signed.sex === "M" ? t.male : t.female)} />
          <Row label={t.nationality} value={signed.nationality} />
          <Row label={t.residence} value={signed.residence_country} />
          <Row label={t.birth} value={<bdi>{displayDay(signed.birth_date)}</bdi>} />
          <Row label={t.birthPlace} value={signed.birth_place} />
          <Row label={signed.document_type ? t[signed.document_type] : t.identity} value={signed.identity_number ? <bdi>{signed.identity_number}</bdi> : t.identityOnArrival} />
          <Row label={t.phone} value={guest.phone && <bdi>{guest.phone}</bdi>} />
          <Row label={t.address} value={signed.address} />
          <Row label={t.children} value={String(signed.children_count)} />
          <Row label={t.property} value={stay.property_title} />
          <Row label={t.guests} value={String(stay.guests_count)} />
          <Row label={t.checkIn} value={<bdi>{displayDay(stay.check_in_date)}{signed.estimated_arrival_time ? ` · ${signed.estimated_arrival_time}` : ""}</bdi>} />
          <Row label={t.checkOut} value={<bdi>{displayDay(stay.check_out_date)}</bdi>} />
          {stay.total_amount !== null && <Row label={t.total} value={<bdi>{displayMoney(stay.total_amount)}</bdi>} />}
        </div>

        {signed.occupants.length > 0 && (
          <section className="mt-5">
            <h3 className="mb-2 font-bold">{t.others}</h3>
            <div className="overflow-x-auto">
              <table className="w-full border-collapse text-[11.5px]">
                <thead>
                  <tr>{[t.adult, t.sex, t.nationality, t.residence, t.birth, t.identity, t.signatureOnArrival].map((label) => <th key={label} className="border border-[#CBD3CC] bg-[#F4F6F3] px-2 py-1 text-start font-semibold">{label}</th>)}</tr>
                </thead>
                <tbody>
                  {signed.occupants.map((person, row) => (
                    <tr key={row}>
                      {[person.full_name, person.sex === "M" ? t.male : t.female, person.nationality, person.residence_country].map((value, index) => <td key={index} className="border border-[#CBD3CC] px-2 py-2">{value}</td>)}
                      <td className="border border-[#CBD3CC] px-2 py-2"><bdi>{displayDay(person.birth_date)}</bdi></td>
                      <td className="border border-[#CBD3CC] px-2 py-2">{person.document_type && t[person.document_type]} <bdi>{person.identity_number}</bdi></td>
                      <td className="h-10 min-w-24 border border-[#CBD3CC]" />
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </section>
        )}

        {contract.terms.length > 0 && <StayContractTerms terms={contract.terms} className="mt-5" />}
        <p className="mt-4 text-[11px] text-[#4F5A53]">{contract.privacy}</p>
        <p className="mt-4 font-semibold">{registration ? t.acceptRegistration : t.accept}</p>

        <div className="mt-4 grid break-inside-avoid grid-cols-2 gap-4">
          <SignatureBox title={t.guestSignature} image={signed.signature} caption={signed.full_name} />
          {!registration && <SignatureBox title={t.agency} image={contract.agency_stamp || null} caption={agency.name} />}
        </div>
        <p className="mt-3 text-[11px] text-[#4F5A53]">{t.signedOn} <bdi>{new Date(signed.signed_at).toLocaleString("fr-FR", { timeZone: MOROCCO_TZ })}</bdi></p>
      </div>
    </article>
  );
}

export function StayContractTerms({ terms, className = "" }: { terms: StayContractData["terms"]; className?: string }) {
  return (
    <ol className={`space-y-2.5 ${className}`}>
      {terms.map((article, index) => (
        <li key={article.title} className="break-inside-avoid"><strong>{index + 1}. {article.title}.</strong> {article.body}</li>
      ))}
    </ol>
  );
}

function Row({ label, value }: { label: string; value: ReactNode }) {
  if (!value) return null;
  return <p className="border-b border-dotted border-[#CBD3CC] py-1"><span className="text-[#4F5A53]">{label} : </span><strong className="font-semibold">{value}</strong></p>;
}

function SignatureBox({ title, image, caption }: { title: string; image: string | null; caption: string }) {
  return (
    <div className="rounded-lg border border-[#CBD3CC] p-3">
      <p className="font-bold">{title}</p>
      <div className="flex h-24 items-center justify-center">
        {/* eslint-disable-next-line @next/next/no-img-element -- data URL */}
        {image && <img src={image} alt={title} className="max-h-24 max-w-full object-contain" />}
      </div>
      <p className="text-center text-[11px]">{caption}</p>
    </div>
  );
}
