"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { ArrowLeft, Copy, FileImage, MessageCircle, Printer, Send } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { RentalShell, useRentalFormat } from "@/components/rental/rental-ui";
import { stayContractLabels } from "@/components/rental/stay-contract-copy";
import { StayContractDocument } from "@/components/rental/stay-contract-document";
import { ApiError } from "@/lib/api";
import { MOROCCO_TZ } from "@/lib/morocco-time";
import { getReservationContract, reservationContractFileUrl, sendReservationContract } from "@/lib/stay-contract";
import type { ReservationContractSummary } from "@/types/rental";
import type { ReservationContract } from "@/types/stay-contract";

const TONES = { pending_signature: "warning", opened: "info", signed: "success" } as const;

export function ContractStatusBadge({ status }: { status: ReservationContractSummary["status"] }) {
  const t = useTranslations("Rental");
  return <Badge tone={TONES[status]}>{t(`contract.status.${status}`)}</Badge>;
}

const linkButton = "inline-flex items-center gap-2 rounded-sm border border-border-strong px-4 py-2 text-sm font-semibold text-text hover:border-gold-primary hover:text-gold-primary";

/** Everything about one stay's digital contract: its link, how it was sent, the ID and the signed document. */
export function ReservationContractPage({ reservationId }: { reservationId: number }) {
  const t = useTranslations("Rental");
  const locale = useLocale();
  const format = useRentalFormat();
  const [contract, setContract] = useState<ReservationContract | null>(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [copied, setCopied] = useState<"url" | "message" | null>(null);

  useEffect(() => {
    getReservationContract(reservationId).then(setContract).catch((e) => setError(e instanceof ApiError ? e.message : t("genericError")));
  }, [reservationId, t]);

  async function send() {
    setBusy(true); setError("");
    try { setContract(await sendReservationContract(reservationId)); }
    catch (e) { setError(e instanceof ApiError ? e.message : t("genericError")); }
    finally { setBusy(false); }
  }

  async function copy(what: "url" | "message") {
    if (!contract) return;
    try { await navigator.clipboard.writeText(contract[what]); setCopied(what); } catch { setError(t("genericError")); }
  }

  const time = (value: string) => new Date(value).toLocaleString(locale === "en" ? "en-GB" : "fr-FR", { timeZone: MOROCCO_TZ, dateStyle: "short", timeStyle: "short" });
  const registration = contract?.kind === "registration";
  const status = contract?.status === "signed" ? "signed" : contract?.opened_at ? "opened" : "pending_signature";
  const back = (
    <Link href="/dashboard/rental/reservations" className={linkButton}><ArrowLeft className="h-4 w-4 rtl:-scale-x-100" />{t("contract.back")}</Link>
  );

  return (
    <RentalShell title={registration ? t("contract.registrationTitle") : t("contract.title")} subtitle={contract ? `${contract.guest.name} · ${contract.stay.property_title}` : ""} action={back}>
      {error && <p role="alert" className="rounded-sm bg-error-surface p-3 text-sm text-error">{error}</p>}
      {!contract ? !error && <Skeleton className="h-60" /> : (
        <>
          <Card>
            <div className="flex flex-wrap items-center justify-between gap-3">
              <p className="text-sm text-text-muted">
                <bdi>{format.day(contract.stay.check_in_date)}</bdi> – <bdi>{format.day(contract.stay.check_out_date)}</bdi>
                {contract.guest.phone && <> · <bdi>{contract.guest.phone}</bdi></>}
              </p>
              <ContractStatusBadge status={status} />
            </div>

            {contract.outdated && <p className="mt-4 rounded-sm bg-warning-surface p-3 text-sm text-warning">{t("contract.outdated")}</p>}

            {contract.status !== "signed" && contract.can_send && (
              <div className="mt-4 space-y-4">
                {registration && <p className="rounded-sm bg-info-surface p-3 text-sm text-text">{t("contract.airbnbHint")}</p>}
                <p dir="ltr" className="break-all rounded-sm bg-surface-muted p-3 font-mono text-xs text-text">{contract.url}</p>
                <div className="flex flex-wrap gap-2">
                  {contract.whatsapp_url && (
                    <a href={contract.whatsapp_url} target="_blank" rel="noopener noreferrer" className={linkButton}><MessageCircle className="h-4 w-4" />{t("contract.openWhatsApp")}</a>
                  )}
                  <button type="button" onClick={() => copy("message")} className={linkButton}><Copy className="h-4 w-4" />{copied === "message" ? t("contract.copied") : t("contract.copyMessage")}</button>
                  <button type="button" onClick={() => copy("url")} className={linkButton}><Copy className="h-4 w-4" />{copied === "url" ? t("contract.copied") : t("contract.copyLink")}</button>
                  {!registration && <Button type="button" size="sm" isLoading={busy} onClick={send}><Send className="h-4 w-4" />{t("contract.resend")}</Button>}
                </div>
                {!registration && (
                  <ul className="space-y-1 text-sm text-text-muted">
                    <li>
                      WhatsApp : {contract.whatsapp_sent_at ? t("contract.sentAt", { date: time(contract.whatsapp_sent_at) }) : t("contract.notSent")}
                      {contract.whatsapp_status && contract.whatsapp_status !== "sent" && <> · <span className="text-warning">{t(`contract.whatsappStatus.${contract.whatsapp_status}`)}</span></>}
                    </li>
                    <li>Email : {contract.email_sent_at ? t("contract.sentAt", { date: time(contract.email_sent_at) }) : t("contract.notSent")}</li>
                  </ul>
                )}
              </div>
            )}
            {contract.status !== "signed" && !contract.can_send && <p className="mt-4 text-sm text-text-muted">{t("contract.closed")}</p>}

            {contract.status === "signed" && (
              <div className="mt-4 flex flex-wrap items-center gap-2">
                <Button type="button" size="sm" onClick={() => window.print()}><Printer className="h-4 w-4" />{t("contract.print")}</Button>
                {contract.files.map((file) => (
                  <a key={file} href={reservationContractFileUrl(reservationId, file)} target="_blank" rel="noopener noreferrer" className={linkButton}><FileImage className="h-4 w-4" />{t(`contract.files.${file}`)}</a>
                ))}
                {contract.identity_purged_at && <span className="text-sm text-text-muted">{t("contract.purged")}</span>}
              </div>
            )}
          </Card>
          {contract.status === "signed" && <StayContractDocument contract={contract} labels={stayContractLabels(locale)} rtl={locale === "ar"} />}
        </>
      )}
    </RentalShell>
  );
}
