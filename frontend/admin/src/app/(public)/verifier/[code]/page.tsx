import type { Metadata } from "next";
import { ContractVerification } from "@/components/contracts/contract-verification";

export const metadata: Metadata = {
  title: "Vérifier un contrat",
  robots: { index: false, follow: false },
};

export default async function VerifyPage({ params }: { params: Promise<{ code: string }> }) {
  return <ContractVerification code={(await params).code} />;
}
