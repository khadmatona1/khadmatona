import { Suspense } from "react";
import { AdsPlatformCallbackPage } from "@/components/ads/connections-page";

export default function AdsGoogleCallbackRoute() {
  return (
    <Suspense fallback={null}>
      <AdsPlatformCallbackPage platform="google" />
    </Suspense>
  );
}
