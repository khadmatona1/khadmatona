"use client";

import { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import { Calculator } from "lucide-react";
import { Card } from "@/components/ui/card";

/** Standard amortised loan: monthly payment for `principal` over `years` at `annualRate` %. */
export function monthlyPayment(principal: number, annualRate: number, years: number): number {
  const months = Math.round(years * 12);
  if (principal <= 0 || months <= 0) return 0;
  const r = annualRate / 100 / 12;
  if (r === 0) return principal / months;
  return (principal * r) / (1 - Math.pow(1 + r, -months));
}

export function LoanSimulator({ price }: { price: number }) {
  const t = useTranslations("PropertyExtras");
  const locale = useLocale();
  const [values, setValues] = useState({ price: String(Math.round(price)), down: "20", years: "20", rate: "4.5" });
  const n = (value: string) => Math.max(0, Number(value.replace(",", ".")) || 0);
  const borrowed = n(values.price) * (1 - Math.min(100, n(values.down)) / 100);
  const monthly = monthlyPayment(borrowed, n(values.rate), Math.min(30, n(values.years)));
  const money = new Intl.NumberFormat(locale, { maximumFractionDigits: 0 });
  const field = "min-h-11 w-full rounded-xl border border-border-strong bg-surface px-3 text-base text-text focus-visible:outline-2 focus-visible:outline-gold-primary";
  const input = (key: keyof typeof values, label: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
    <label className="flex flex-col gap-1.5 text-sm font-semibold text-text">
      {label}
      <input type="number" inputMode="decimal" min={0} value={values[key]} onChange={(e) => setValues((v) => ({ ...v, [key]: e.target.value }))} className={field} {...props} />
    </label>
  );

  return (
    <Card radius="md">
      <p className="mb-4 flex items-center gap-2 text-[0.7rem] font-bold tracking-wide text-text-muted uppercase">
        <Calculator size={16} className="text-gold-primary" aria-hidden="true" />
        {t("loanTitle")}
      </p>
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
        {input("price", t("loanPrice"), { step: 1000 })}
        {input("down", t("loanDown"), { max: 100, step: 5 })}
        {input("years", t("loanYears"), { max: 30, step: 1 })}
        {input("rate", t("loanRate"), { max: 20, step: 0.1 })}
      </div>
      <div className="mt-4 flex flex-wrap items-end justify-between gap-3 rounded-xl bg-gold-primary/10 p-4" aria-live="polite">
        <div>
          <p className="text-xs text-text-muted">{t("loanMonthly")}</p>
          <p className="font-display text-2xl font-semibold text-text">{money.format(monthly)} DH</p>
        </div>
        <p className="text-sm text-text-muted">{t("loanBorrowed")} : {money.format(borrowed)} DH</p>
      </div>
      <p className="mt-3 text-xs text-text-muted">{t("loanNote")}</p>
    </Card>
  );
}
