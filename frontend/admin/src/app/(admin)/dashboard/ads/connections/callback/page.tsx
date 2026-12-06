import { Suspense } from "react";
import { AdsConnectionCallbackPage } from "@/components/ads/connections-page";

export default function AdsConnectionCallbackRoute() {
  return (
    <Suspense fallback={null}>
      <AdsConnectionCallbackPage />
    </Suspense>
  );
}
