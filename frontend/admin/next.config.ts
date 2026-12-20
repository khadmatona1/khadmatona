import type { NextConfig } from "next";
import createNextIntlPlugin from "next-intl/plugin";

const withNextIntl = createNextIntlPlugin("./src/i18n/request.ts");

const isDev = process.env.NODE_ENV === "development";

// No nonce plumbing (that requires forcing every page into dynamic
// rendering - a real performance/behavior change this audit shouldn't make
// unasked). 'unsafe-inline' is required for the layout's inline
// NO_FLASH_THEME_SCRIPT and for React's inline `style={{...}}` usage
// (Hero/SocialProofBadge animation delays) - see next/dist/docs/.../
// content-security-policy.md's own "Without Nonces" section for this exact
// trade-off. img-src lists every host actually hotlinked: Cloudinary
// (property/blog photos), Pinterest (hero background, see images.remotePatterns
// below), Google (review author photos from the Places API).
//
// Google Ads tag (src/lib/analytics/google-ads.ts): gtag.js and its
// conversion/remarketing pings, as listed in Google's CSP guide for the Ads
// tag. www.google.co.ma covers Moroccan visitors (the ping can use the
// visitor's country domain; CSP has no wildcard TLD).
const GOOGLE_ADS_SCRIPT =
  "https://www.googletagmanager.com https://googleads.g.doubleclick.net https://www.googleadservices.com https://www.google.com";
const GOOGLE_ADS_PING =
  "https://www.google.com https://www.google.co.ma https://googleads.g.doubleclick.net https://www.googleadservices.com https://www.googletagmanager.com https://*.google-analytics.com https://*.analytics.google.com";
// Meta Pixel + TikTok Pixel (ids set in Paramètres > Suivi des publicités).
const PIXELS_SCRIPT = "https://connect.facebook.net https://analytics.tiktok.com";
const PIXELS_PING = "https://www.facebook.com https://connect.facebook.net https://analytics.tiktok.com https://*.tiktok.com https://*.tiktokw.us";
const cspHeader = `
  default-src 'self';
  script-src 'self' 'unsafe-inline'${isDev ? " 'unsafe-eval'" : ""} ${GOOGLE_ADS_SCRIPT} ${PIXELS_SCRIPT};
  style-src 'self' 'unsafe-inline';
  img-src 'self' data: blob: https://res.cloudinary.com https://i.pinimg.com https://*.googleusercontent.com https://*.fbcdn.net ${GOOGLE_ADS_PING} ${PIXELS_PING};
  font-src 'self';
  connect-src 'self' https://api.cloudinary.com ${GOOGLE_ADS_PING} ${PIXELS_PING};
  frame-src 'self' https://td.doubleclick.net https://www.googletagmanager.com https://www.facebook.com https://www.google.com https://www.youtube-nocookie.com https://www.instagram.com https://www.tiktok.com;
  object-src 'none';
  base-uri 'self';
  form-action 'self';
  frame-ancestors 'none';
  upgrade-insecure-requests;
`
  .replace(/\s{2,}/g, " ")
  .trim();

const nextConfig: NextConfig = {
  // Emits a self-contained .next/standalone/server.js with only the
  // production node_modules it actually needs - the production Dockerfile
  // copies just that output, not the whole node_modules tree. Only for
  // that self-hosted Docker build though: Vercel (which auto-sets its own
  // VERCEL env var during every build) has its own separate deployment/
  // file-tracing pipeline that doesn't use this output mode at all -
  // leaving "standalone" on unconditionally made Vercel's build fail with
  // ENOENT on .next/next-server.js.nft.json.
  output: process.env.VERCEL ? undefined : "standalone",
  // Removes the `X-Powered-By: Next.js` framework-fingerprint header.
  poweredByHeader: false,
  async headers() {
    return [
      {
        source: "/(.*)",
        headers: [
          { key: "Content-Security-Policy", value: cspHeader },
          { key: "X-Frame-Options", value: "DENY" },
          { key: "X-Content-Type-Options", value: "nosniff" },
          { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
          {
            key: "Permissions-Policy",
            value: "camera=(), microphone=(), geolocation=()",
          },
          // Only meaningful over HTTPS (Vercel), harmless as a no-op locally.
          {
            key: "Strict-Transport-Security",
            value: "max-age=63072000; includeSubDomains; preload",
          },
        ],
      },
    ];
  },
  images: {
    // Only the hero background (components/home/hero.tsx) goes through
    // next/image - it's hotlinked from Pinterest, and this remote pattern
    // is what makes that URL allowed. Property/blog cover images stay as
    // plain <img> on purpose: Cloudinary already serves them through
    // f_auto,q_auto at its own CDN edge (see CloudinaryUrlGenerator.php),
    // so routing them through Next's own image optimizer too would
    // re-process already-optimized bytes for no real benefit.
    remotePatterns: [
      {
        protocol: "https",
        hostname: "i.pinimg.com",
      },
    ],
  },
  experimental: {
    // Off: this cache serves stale fetch() responses across dev-server
    // reloads (even for cache: "no-store" requests) until a full page
    // navigation - confusing when chasing down a backend fix that isn't
    // showing up. See node_modules/next/dist/docs/.../serverComponentsHmrCache.md.
    serverComponentsHmrCache: false,
    // Off: on by default since Next 16.1 (turbopackFileSystemCache.md), but
    // its lockfile uses a filesystem lock that fails with EACCES over the
    // Windows bind mount used by compose.yaml's dev container ("Permission
    // denied (os error 13)"), crashing the container right after boot.
    turbopackFileSystemCacheForDev: false,
  },
  // Mirrors vercel.json's rewrites for `next dev`/self-hosted `next start`,
  // neither of which read vercel.json - without this, lib/api.ts's browser
  // requests (deliberately relative, see resolveApiUrl()'s docblock) would
  // 404 locally since there's no proxy without it. Keeps local dev and the
  // deployed-on-Vercel case behave identically: the browser always talks to
  // its own origin, same-site cookies work the same way in both.
  async rewrites() {
    const backend = process.env.NEXT_PUBLIC_API_URL || "http://localhost";
    return [
      { source: "/sanctum/:path*", destination: `${backend}/sanctum/:path*` },
      { source: "/api/:path*", destination: `${backend}/api/:path*` },
    ];
  },
};

export default withNextIntl(nextConfig);
