import { api } from "@/lib/api";
import type { ReservationContract, StayContractData, StayContractFile } from "@/types/stay-contract";

export function getStayContract(token: string): Promise<StayContractData> {
  return api.get(`/api/v1/rental/stay-contracts/${encodeURIComponent(token)}`);
}

export function signStayContract(token: string, values: FormData): Promise<StayContractData> {
  return api.postForm(`/api/v1/rental/stay-contracts/${encodeURIComponent(token)}/sign`, values);
}

const reservationContract = (id: number) => `/api/v1/rental/reservations/${id}/contract`;

export function getReservationContract(id: number): Promise<ReservationContract> {
  return api.get(reservationContract(id));
}

export function sendReservationContract(id: number): Promise<ReservationContract> {
  return api.post(`${reservationContract(id)}/send`);
}

export const reservationContractFileUrl = (id: number, file: StayContractFile) => `${reservationContract(id)}/files/${file}`;
