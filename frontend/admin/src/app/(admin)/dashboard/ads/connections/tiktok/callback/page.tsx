import { Suspense } from "react";
import { AdsPlatformCallbackPage } from "@/components/ads/connections-page";

export default function AdsTikTokCallbackRoute() {
  return (
    <Suspense fallback={null}>
      <AdsPlatformCallbackPage platform="tiktok" />
    </Suspense>
  );
}
