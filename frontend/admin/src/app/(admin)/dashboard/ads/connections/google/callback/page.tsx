import { Suspense } from "react";
import { AdsGoogleCallbackPage } from "@/components/ads/connections-page";

export default function AdsGoogleCallbackRoute() {
  return (
    <Suspense fallback={null}>
      <AdsGoogleCallbackPage />
    </Suspense>
  );
}
