import type { Metadata } from "next";
import { ContractSigningPage } from "@/components/contracts/contract-signing-page";

export const metadata: Metadata = {
  title: "Signature du contrat",
  robots: { index: false, follow: false },
};

export default async function SignerPage({ params }: { params: Promise<{ token: string }> }) {
  return <ContractSigningPage token={(await params).token} />;
}
