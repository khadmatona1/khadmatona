import Script from "next/script";
import { googleAdsId } from "@/lib/analytics/google-ads";

/**
 * Loads the Google Ads tag (gtag.js) on the public site, after the page is
 * interactive so it never delays rendering. Renders nothing when no tag id
 * is configured. Conversions are sent by reportGoogleAdsConversion().
 */
export function GoogleAdsTag() {
  const id = googleAdsId();
  if (!id) return null;

  return (
    <>
      <Script
        src={`https://www.googletagmanager.com/gtag/js?id=${id}`}
        strategy="afterInteractive"
      />
      <Script id="google-ads-gtag" strategy="afterInteractive">
        {`window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
window.gtag = gtag;
gtag('js', new Date());
gtag('config', '${id}');`}
      </Script>
    </>
  );
}
