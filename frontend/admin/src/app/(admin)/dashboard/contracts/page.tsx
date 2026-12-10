import { Suspense } from "react";
import { ContractsWorkspace } from "@/components/contracts/contracts-workspace";

export default function ContractsPage() {
  return (
    <Suspense>
      <ContractsWorkspace />
    </Suspense>
  );
}
