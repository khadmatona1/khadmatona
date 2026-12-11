"use client";

import { useEffect, useState } from "react";
import QRCode from "qrcode";
import { buildSheet, formatDate, templateById, type AgencySettings, type ContractValues } from "@/lib/contracts/render";
import type { ContractLanguage } from "@/lib/contracts/templates";

/** The A4 page, used in the back office (preview + print) and on the client's signing page. */
export function ContractSheet({
  templateId,
  values,
  language,
  settings,
  reference,
  verificationCode,
  signatures = {},
}: {
  templateId: string;
  values: ContractValues;
  language: ContractLanguage;
  settings: AgencySettings | null;
  reference: string | null;
  verificationCode: string | null;
  signatures?: Record<string, { image: string | null; signedAt: string | null }>;
}) {
  const template = templateById(templateId);
  const agency = settings?.agency_name || "KHADMATONA GROUP";
  const sheet = buildSheet(template, values, language, agency);
  const verifyUrl = verificationCode && typeof window !== "undefined" ? `${window.location.origin}/verifier/${verificationCode}` : null;
  const [qr, setQr] = useState<string | null>(null);

  useEffect(() => {
    if (!verifyUrl) return;
    let alive = true;
    QRCode.toDataURL(verifyUrl, { margin: 0, width: 160, errorCorrectionLevel: "M" }).then((url) => alive && setQr(url)).catch(() => {});
    return () => {
      alive = false;
    };
  }, [verifyUrl]);

  const legal = [settings?.rc && `RC ${settings.rc}`, settings?.ice && `ICE ${settings.ice}`, settings?.if && `IF ${settings.if}`, settings?.patente && `Patente ${settings.patente}`, settings?.agency_phone && `Tél ${settings.agency_phone}`]
    .filter(Boolean)
    .join(" · ");
  const arabicFont = { fontFamily: "'Noto Naskh Arabic', 'Geeza Pro', 'Arial', serif" };

  return (
    <div
      className="contract-sheet mx-auto flex w-[640px] max-w-none flex-col gap-4 bg-white px-12 py-11 text-[12.5px] leading-[1.6] text-[#101412] shadow-[0_6px_28px_rgba(15,23,20,0.14)]"
      style={{ minHeight: 905 }}
      dir={sheet.dir}
    >
      <div dir="ltr" className="flex justify-between gap-4 border-b-2 border-[#0F1714] pb-3">
        <div>
          <div className="text-[15px] font-bold tracking-[0.14em]">
            {agency.replace(/\s*GROUP$/i, "")} {/GROUP$/i.test(agency) && <span className="text-[#B58125]">GROUP</span>}
          </div>
          <div className="text-[10.5px] text-[#48524C]">Agence immobilière · {settings?.agency_address || "Marrakech"}</div>
          {legal && <div className="text-[10.5px] text-[#48524C]">{legal}</div>}
        </div>
        <div className="text-right text-[10.5px] text-[#48524C]">
          <div className="font-semibold text-[#101412]">{reference ? `N° ${reference}` : "Brouillon non enregistré"}</div>
          <div>{values.lieu || "Marrakech"}, le {values.date_acte ? formatDate(values.date_acte) : "……"}</div>
        </div>
      </div>

      <div className="text-center">
        <div className="text-lg font-bold tracking-[0.04em]" style={language === "ar" ? arabicFont : undefined}>{sheet.title}</div>
        {sheet.title2 && <div className="text-[17px] font-bold" dir="rtl" style={arabicFont}>{sheet.title2}</div>}
        <div className="text-[11px] text-[#48524C]">{sheet.law}</div>
      </div>

      <div className="font-semibold">{sheet.between}</div>
      <div className="grid grid-cols-2 gap-3">
        {sheet.parties.map((party) => (
          <div key={party.label} className="rounded-md border border-[#D5DCD6] px-3 py-2.5" style={language === "ar" ? arabicFont : undefined}>
            <div className="mb-1 font-bold text-[#145A36]">{party.label}</div>
            {party.lines.map((line, index) => (
              <div key={index}>{line}</div>
            ))}
          </div>
        ))}
      </div>

      <div className="flex flex-col gap-2.5">
        {sheet.articles.map((article, index) => (
          <div key={index} className={sheet.bilingual ? "grid grid-cols-2 gap-[18px]" : ""}>
            {sheet.showFr && (
              <p dir="ltr" className="m-0 text-justify">
                {article.hfr && <strong>{article.hfr} </strong>}
                {article.fr}
              </p>
            )}
            {sheet.showAr && (
              <p dir="rtl" className="m-0 text-justify text-[13.5px]" style={arabicFont}>
                {article.har && <strong>{article.har} </strong>}
                {article.ar}
              </p>
            )}
          </div>
        ))}
      </div>

      <div className="mt-1.5" style={language === "ar" ? arabicFont : undefined}>{sheet.done}</div>
      <div className="grid grid-cols-3 gap-3">
        {sheet.sigs.map((sig) => {
          const signed = signatures[sig.slot];
          return (
            <div key={sig.slot} className="relative flex h-[104px] flex-col rounded-md border border-dashed border-[#A9B5AD] px-2.5 py-2 text-[11px] text-[#48524C]">
              <div className="font-bold text-[#101412]">{sig.label}</div>
              {!(sig.slot === "agency" && settings?.agency_stamp) && <div>{sig.hint}</div>}
              {sig.slot === "agency" && settings?.agency_stamp && (
                <div className="mt-1 flex min-h-0 flex-1 items-center justify-center">
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={settings.agency_stamp} alt="Cachet et signature de l’agence" className="max-h-[62px] max-w-[85%] object-contain" />
                </div>
              )}
              {signed?.image && (
                <>
                  {/* eslint-disable-next-line @next/next/no-img-element */}
                  <img src={signed.image} alt={`Signature ${sig.label}`} className="mt-auto max-h-12 object-contain" />
                  <div className="text-[9px] text-[#0369A1]">Signé en ligne{signed.signedAt ? ` le ${new Date(signed.signedAt).toLocaleString("fr-FR", { timeZone: "Africa/Casablanca" })}` : ""}</div>
                </>
              )}
            </div>
          );
        })}
      </div>

      <div dir="ltr" className="mt-auto flex items-end justify-between gap-4 border-t border-[#DCE2DC] pt-2.5">
        <div className="text-[9.5px] leading-[1.5] text-[#5B665F]">
          <div>{agency} · khadmatona.com{reference ? ` · ${reference}` : ""} · Page 1/1</div>
          {verifyUrl ? (
            <>
              <div>Scannez le QR pour vérifier que ce document est authentique :</div>
              <div className="font-semibold text-[#101412]">{verifyUrl.replace(/^https?:\/\//, "")}</div>
            </>
          ) : (
            <div>Le QR de vérification apparaît après l’enregistrement.</div>
          )}
        </div>
        {/* eslint-disable-next-line @next/next/no-img-element */}
        {qr && <img src={qr} alt="QR code de vérification" width={64} height={64} className="shrink-0" />}
      </div>
    </div>
  );
}
