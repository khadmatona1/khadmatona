/** Public site identity, shared by metadata, sitemap, robots and JSON-LD. */
export const SITE_URL = (process.env.NEXT_PUBLIC_SITE_URL ?? "https://khadmatona.com").replace(/\/$/, "");
export const SITE_NAME = "KHADMATONA Group";

/** 1200x630 share card (WhatsApp, Facebook...) cut from the hero picture by Cloudinary. */
export const DEFAULT_SHARE_IMAGE =
  "https://res.cloudinary.com/udflrhgq/image/upload/c_fill,g_auto,w_1200,h_630,q_auto,f_jpg/v1785339657/Gemini_Generated_Image_34qjdo34qjdo34qj_apkvcr.png";

/** A Cloudinary picture resized to a 1200x630 share card; other hosts are returned as is. */
export function shareImage(url: string | null | undefined): string {
  if (!url) return DEFAULT_SHARE_IMAGE;
  return url.includes("res.cloudinary.com") && url.includes("/upload/")
    ? url.replace("/upload/", "/upload/c_fill,g_auto,w_1200,h_630,q_auto,f_jpg/")
    : url;
}

/** Plain text excerpt for meta descriptions. */
export function excerpt(text: string | null | undefined, max = 160): string | undefined {
  if (!text) return undefined;
  const plain = text.replace(/<[^>]+>/g, " ").replace(/[#*_>`]/g, "").replace(/\s+/g, " ").trim();
  return plain.length > max ? `${plain.slice(0, max - 1).trimEnd()}…` : plain || undefined;
}

/**
 * A page's openGraph block. Next replaces (doesn't merge) the layout's
 * openGraph when a page sets one, so the defaults are repeated here.
 */
export function pageOpenGraph(path: string, overrides: Record<string, unknown> = {}) {
  return {
    siteName: SITE_NAME,
    type: "website" as const,
    locale: "fr_MA",
    url: path,
    images: [{ url: DEFAULT_SHARE_IMAGE, width: 1200, height: 630, alt: SITE_NAME }],
    ...overrides,
  };
}
