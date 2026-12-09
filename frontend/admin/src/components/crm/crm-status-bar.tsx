"use client";

import { useState } from "react";
import { BellRing } from "lucide-react";
import { Button } from "@/components/ui/button";
import { ApiError } from "@/lib/api";
import {
  CRM_STATUSES,
  DISQUALIFICATION_REASONS,
  REMIND_MODES,
  dateTimeFormatter,
  fromLocalInput,
  toLocalInput,
} from "@/lib/crm";
import { modal } from "@/lib/modal";
import { updateCrmStatus } from "@/lib/whatsapp";
import type { CrmStatus, RemindMode, WhatsAppConversation } from "@/types/whatsapp";

/** What the reminder will be, in words, for the chosen callback and mode. */
function reminderPreview(local: string, mode: RemindMode): string | null {
  if (!local) return null;
  const callback = new Date(fromLocalInput(local));
  if (Number.isNaN(callback.getTime())) return null;
  let at: Date;
  if (mode === "heure") at = new Date(callback.getTime() - 3_600_000);
  else if (mode === "jour") {
    const nine = new Date(fromLocalInput(`${local.split("T")[0]}T09:00`));
    at = nine < callback ? nine : callback;
  } else at = new Date(callback.getTime() - 86_400_000);
  return dateTimeFormatter.format(at);
}

/**
 * The pipeline buttons on a conversation. "Reporté" opens the callback form
 * (date the customer gave + when to be reminded, the day before by default);
 * "Disqualifié" asks why. The other statuses apply in one click.
 */
export function CrmStatusBar({
  conversation,
  onChange,
  layout = "bar",
}: {
  conversation: WhatsAppConversation;
  onChange: (updated: WhatsAppConversation) => void;
  /** "panel": a coloured status picker for the client file (narrow column). */
  layout?: "bar" | "panel";
}) {
  const [pending, setPending] = useState<CrmStatus | null>(null);
  const [saving, setSaving] = useState(false);
  const [callbackLocal, setCallbackLocal] = useState(conversation.callback_at ? toLocalInput(conversation.callback_at) : "");
  const [mode, setMode] = useState<RemindMode>(conversation.remind_mode ?? "veille");
  const [note, setNote] = useState(conversation.callback_note ?? "");
  const [reason, setReason] = useState(conversation.disqualification_reason ?? "not_interested");

  const current = conversation.crm_status ?? "nouveau";
  const open = pending;

  async function save(status: CrmStatus, extra: Record<string, unknown> = {}) {
    setSaving(true);
    try {
      const updated = await updateCrmStatus(conversation.id, { status, ...extra });
      onChange(updated);
      setPending(null);
    } catch (caught) {
      modal.error(caught instanceof ApiError ? caught.message : "Le statut n’a pas pu être enregistré.");
    } finally {
      setSaving(false);
    }
  }

  function pick(status: CrmStatus) {
    if (status === "reporte" || status === "disqualifie") {
      setPending(status === pending ? null : status);
      return;
    }
    if (status !== current) save(status);
  }

  const preview = reminderPreview(callbackLocal, mode);

  const currentStatus = CRM_STATUSES.find((s) => s.value === (pending ?? current)) ?? CRM_STATUSES[0];

  return (
    <div className={layout === "bar" ? "border-b border-border" : "flex flex-col gap-2"}>
      {layout === "panel" ? (
        <div className="flex items-center gap-3">
          <span className="w-24 shrink-0 text-sm font-semibold text-text-muted">Statut</span>
          <select
            aria-label="Statut du client"
            value={pending ?? current}
            disabled={saving}
            onChange={(e) => pick(e.target.value as CrmStatus)}
            className="min-h-[42px] w-full rounded-xl border-2 px-3 text-sm font-bold outline-none"
            style={{ borderColor: currentStatus.color, background: currentStatus.soft, color: currentStatus.color }}
          >
            {CRM_STATUSES.map((s) => (
              <option key={s.value} value={s.value} style={{ color: "#1A1D23", background: "#fff" }}>
                {s.label}
              </option>
            ))}
          </select>
        </div>
      ) : (
      <div className="flex flex-wrap gap-1.5 px-4 py-2.5" role="group" aria-label="Statut du client">
        {CRM_STATUSES.map((s) => {
          const active = current === s.value;
          const opened = open === s.value;
          return (
            <button
              key={s.value}
              type="button"
              onClick={() => pick(s.value)}
              disabled={saving}
              aria-pressed={active}
              className="min-h-[34px] rounded-full border px-3 text-xs font-bold transition-colors disabled:opacity-60"
              style={{
                borderColor: active || opened ? s.color : "var(--color-border, #E4E4E7)",
                background: active ? s.color : opened ? s.soft : "transparent",
                color: active ? "#fff" : s.color,
              }}
            >
              {s.label}
            </button>
          );
        })}
      </div>
      )}

      {current === "reporte" && conversation.callback_at && pending !== "reporte" && (
        <p className={`flex flex-wrap items-center gap-x-2 gap-y-1 bg-[#FFFBEB] px-4 py-2 text-xs text-[#78350F] ${layout === "panel" ? "rounded-xl" : ""}`}>
          <BellRing className="h-3.5 w-3.5" aria-hidden="true" />
          <span>
            À rappeler <b>{dateTimeFormatter.format(new Date(conversation.callback_at))}</b>
            {conversation.remind_at && <> · notification {dateTimeFormatter.format(new Date(conversation.remind_at))}</>}
            {conversation.callback_note && <> · « {conversation.callback_note} »</>}
          </span>
          <button type="button" className="font-semibold underline" onClick={() => setPending("reporte")}>
            Modifier
          </button>
        </p>
      )}

      {pending === "reporte" && (
        <div className={`flex flex-col gap-2.5 bg-[#FFFBEB] px-4 py-3 text-sm text-[#78350F] ${layout === "panel" ? "rounded-xl" : ""}`}>
          <div className="flex flex-wrap items-end gap-3">
            <label className="flex flex-col gap-1 text-xs font-semibold">
              Le client a dit de rappeler le
              <input
                type="datetime-local"
                value={callbackLocal}
                onChange={(e) => setCallbackLocal(e.target.value)}
                className="rounded-md border border-[#FDE68A] bg-white px-2 py-1.5 text-sm text-text"
              />
            </label>
            <div className="flex flex-col gap-1 text-xs font-semibold">
              Me prévenir
              <div className="flex flex-wrap gap-1">
                {REMIND_MODES.map((m) => (
                  <button
                    key={m.value}
                    type="button"
                    onClick={() => setMode(m.value)}
                    aria-pressed={mode === m.value}
                    className="rounded-full border px-2.5 py-1.5 text-xs font-semibold"
                    style={{
                      borderColor: mode === m.value ? "#D97706" : "#FDE68A",
                      background: mode === m.value ? "#D97706" : "#fff",
                      color: mode === m.value ? "#fff" : "#78350F",
                    }}
                  >
                    {m.label}
                  </button>
                ))}
              </div>
            </div>
            <label className="flex min-w-[12rem] flex-1 flex-col gap-1 text-xs font-semibold">
              Note (facultatif)
              <input
                value={note}
                maxLength={255}
                onChange={(e) => setNote(e.target.value)}
                placeholder="Ex. attend son mari"
                className="rounded-md border border-[#FDE68A] bg-white px-2 py-1.5 text-sm text-text"
              />
            </label>
          </div>
          <div className="flex flex-wrap items-center gap-3">
            {preview && <span className="text-xs font-semibold">Notification : {preview}</span>}
            <span className="ms-auto flex gap-2">
              <Button size="sm" variant="secondary" onClick={() => setPending(null)}>
                Annuler
              </Button>
              <Button
                size="sm"
                isLoading={saving}
                disabled={!callbackLocal}
                onClick={() =>
                  save("reporte", { callback_at: fromLocalInput(callbackLocal), remind_mode: mode, callback_note: note || null })
                }
              >
                Programmer le rappel
              </Button>
            </span>
          </div>
        </div>
      )}

      {pending === "disqualifie" && (
        <div className={`flex flex-wrap items-end gap-3 bg-[#F4F4F5] px-4 py-3 text-sm ${layout === "panel" ? "rounded-xl" : ""}`}>
          <label className="flex flex-col gap-1 text-xs font-semibold text-text">
            Pourquoi ?
            <select
              value={reason}
              onChange={(e) => setReason(e.target.value)}
              className="rounded-md border border-border bg-white px-2 py-1.5 text-sm text-text"
            >
              {DISQUALIFICATION_REASONS.map((r) => (
                <option key={r.value} value={r.value}>
                  {r.label}
                </option>
              ))}
            </select>
          </label>
          <span className="ms-auto flex gap-2">
            <Button size="sm" variant="secondary" onClick={() => setPending(null)}>
              Annuler
            </Button>
            <Button size="sm" isLoading={saving} onClick={() => save("disqualifie", { disqualification_reason: reason })}>
              Disqualifier
            </Button>
          </span>
        </div>
      )}
    </div>
  );
}
