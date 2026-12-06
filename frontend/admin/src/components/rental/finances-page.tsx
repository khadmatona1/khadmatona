"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useTranslations } from "next-intl";
import { Plus } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Card } from "@/components/ui/card";
import { Pagination } from "@/components/ui/pagination";
import { Skeleton } from "@/components/ui/skeleton";
import { Table, TableBody, TableCell, TableHead, TableHeaderCell, TableRow } from "@/components/ui/table";
import { ApiError } from "@/lib/api";
import { listExpenses } from "@/lib/finance-module";
import { modal } from "@/lib/modal";
import { getRentalStatement } from "@/lib/rental";
import { ExpenseForm } from "@/components/finance/module/expense-form";
import { LABELS, Pill, dh, partyTone } from "@/components/finance/module/finance-ui";
import { MonthPicker, RentalShell, businessToday, useRentalFormat } from "@/components/rental/rental-ui";
import { StatementView } from "@/components/rental/statement-view";
import type { ExpenseList } from "@/types/finance-module";
import type { Statement } from "@/types/rental";

function lastDayOf(month: string): string {
  const date = new Date(`${month}-01T00:00:00Z`);
  date.setUTCMonth(date.getUTCMonth() + 1, 0);
  return date.toISOString().slice(0, 10);
}

/**
 * Revenus / dépenses and the owner / KHADMATONA split, one month at a time.
 * Property expenses come from the Finance module's single expense journal.
 */
export function FinancesPage() {
  const t = useTranslations("Rental");
  const format = useRentalFormat();
  const [month, setMonth] = useState(businessToday().slice(0, 7));
  const [statement, setStatement] = useState<Statement | null>(null);
  const [expenses, setExpenses] = useState<ExpenseList | null>(null);
  const [version, setVersion] = useState(0);
  const [page, setPage] = useState(1);

  useEffect(() => {
    let cancelled = false;
    getRentalStatement(month)
      .then((result) => { if (!cancelled) setStatement(result); })
      .catch((caught) => { if (!cancelled) modal.error(caught instanceof ApiError ? caught.message : t("genericError")); });
    listExpenses({ scope: "property", from: `${month}-01`, to: lastDayOf(month), page, per_page: 15 })
      .then((result) => { if (!cancelled) setExpenses(result); })
      .catch(() => { if (!cancelled) setExpenses(null); });
    return () => { cancelled = true; };
    // eslint-disable-next-line react-hooks/exhaustive-deps -- `t` is stable per locale render
  }, [month, version, page]);

  const refresh = () => setVersion((v) => v + 1);
  const openForm = () => modal.custom({ title: "Nouvelle dépense", content: <ExpenseForm defaultPropertyId={undefined} onSaved={refresh} /> });

  return (
    <RentalShell
      title={t("finances.title")}
      subtitle={t("finances.subtitle")}
      action={
        <div className="flex flex-wrap items-center gap-2">
          <MonthPicker value={month} onChange={(next) => { setMonth(next); setPage(1); }} />
          <Button type="button" onClick={openForm}><Plus className="h-4 w-4" />{t("finances.addExpense")}</Button>
        </div>
      }
    >
      {statement ? <StatementView statement={statement} /> : <Skeleton className="h-64 w-full" />}

      <Card>
        <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
          <p className="text-[0.7rem] font-bold tracking-wide text-text-muted uppercase">{t("finances.otherExpenses")}</p>
          <Link href="/dashboard/finance/depenses" className="text-sm font-semibold text-gold-primary hover:underline">Journal des dépenses →</Link>
        </div>
        {!expenses?.items.length ? (
          <p className="text-sm text-text-muted">{t("finances.noExpenses")}</p>
        ) : (
          <Table>
            <TableHead>
              <TableHeaderCell>{t("fields.incurredOn")}</TableHeaderCell>
              <TableHeaderCell>{t("fields.property")}</TableHeaderCell>
              <TableHeaderCell>{t("fields.label")}</TableHeaderCell>
              <TableHeaderCell align="end">{t("fields.amount")}</TableHeaderCell>
              <TableHeaderCell>{t("fields.chargedTo")}</TableHeaderCell>
            </TableHead>
            <TableBody>
              {expenses.items.map((expense) => (
                <TableRow key={expense.id}>
                  <TableCell label={t("fields.incurredOn")}>{format.day(expense.paid_on)}</TableCell>
                  <TableCell label={t("fields.property")} className="max-w-[220px] truncate">{expense.property_title}</TableCell>
                  <TableCell label={t("fields.label")}>
                    {expense.label}
                    <span className="block text-[0.72rem] text-text-muted">{expense.category} · {expense.reference}</span>
                  </TableCell>
                  <TableCell label={t("fields.amount")} className="text-end font-mono tabular-nums">{dh(expense.amount)}</TableCell>
                  <TableCell label={t("fields.chargedTo")}><Pill tone={partyTone(expense.charged_to)}>{LABELS.party[expense.charged_to]}</Pill></TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        )}
        {expenses?.pagination && <div className="mt-4"><Pagination pagination={expenses.pagination} onPageChange={setPage} /></div>}
      </Card>
    </RentalShell>
  );
}
