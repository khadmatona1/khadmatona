import { AnalyticsProvider } from "@/components/analytics/analytics-provider";
import { AdPixels } from "@/components/analytics/ad-pixels";
import { GoogleAdsTag } from "@/components/analytics/google-ads-tag";
import { TrackedPagesOnly } from "@/components/analytics/tracked-pages-only";
import { FloatingWhatsApp } from "@/components/layout/floating-whatsapp";
import { SiteFooter } from "@/components/layout/site-footer";
import { SiteHeader } from "@/components/layout/site-header";
import { PageTransition } from "@/components/ui/page-transition";

/**
 * The public showcase site. Deliberately has no AuthProvider/session check
 * of any kind - these pages must render for anonymous visitors with zero
 * dependency on auth state. See `(admin)/layout.tsx` for where auth is
 * actually scoped.
 */
export default function PublicLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <>
      {/* Not on the pages opened with a secret contract link. */}
      <TrackedPagesOnly>
        {/* Anonymous visitor analytics - renders nothing, never blocks. */}
        <AnalyticsProvider />
        {/* Google Ads tag: conversions for the Google campaigns. */}
        <GoogleAdsTag />
        {/* Meta + TikTok pixels (ids set in Paramètres). */}
        <AdPixels />
      </TrackedPagesOnly>
      <SiteHeader />
      <main id="main-content" tabIndex={-1} className="public-site flex-1">
        <PageTransition>{children}</PageTransition>
      </main>
      <SiteFooter />
      <FloatingWhatsApp />
    </>
  );
}
