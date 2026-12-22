import { ReservationContractPage } from "@/components/rental/reservation-contract-page";

// The API limits commercials to the stays of their own properties.
export default async function Page({ params }: { params: Promise<{ id: string }> }) {
  return <ReservationContractPage reservationId={Number((await params).id)} />;
}
