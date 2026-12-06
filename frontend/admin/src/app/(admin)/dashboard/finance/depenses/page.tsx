import { Suspense } from "react";
import { ExpenseJournalPage } from "@/components/finance/module/expense-journal";

export default function FinanceExpensesPage() {
  return (
    <Suspense>
      <ExpenseJournalPage />
    </Suspense>
  );
}
