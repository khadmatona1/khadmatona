import type { MetadataRoute } from "next";
import { listPosts } from "@/lib/blog";
import { listProperties } from "@/lib/properties";
import { SITE_URL } from "@/lib/site";

const STATIC_PAGES = ["/", "/properties", "/reserver", "/services", "/register-property", "/partner-with-us", "/blog", "/about", "/contact", "/confidentialite"];

// Otherwise new/removed properties would never appear without a rebuild.
export const revalidate = 3600;

async function propertyEntries(): Promise<MetadataRoute.Sitemap> {
  const entries: MetadataRoute.Sitemap = [];
  for (let page = 1; page <= 10; page++) {
    const { properties, pagination } = await listProperties({ page, perPage: 100, sort: "-created_at" });
    for (const property of properties) {
      entries.push({
        url: `${SITE_URL}/properties/${property.id}`,
        lastModified: property.updated_at,
        changeFrequency: "weekly",
        priority: 0.8,
        images: property.cover_image ? [property.cover_image] : undefined,
      });
    }
    if (!pagination || page >= pagination.last_page) break;
  }
  return entries;
}

async function postEntries(): Promise<MetadataRoute.Sitemap> {
  const { posts } = await listPosts({ perPage: 100 });
  return posts.map((post) => ({ url: `${SITE_URL}/blog/${post.slug}`, lastModified: post.updated_at, changeFrequency: "monthly", priority: 0.6 }));
}

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const staticEntries: MetadataRoute.Sitemap = STATIC_PAGES.map((path) => ({
    url: `${SITE_URL}${path}`,
    lastModified: new Date(),
    changeFrequency: path === "/" || path === "/properties" ? "daily" : "monthly",
    priority: path === "/" ? 1 : 0.7,
  }));
  // If the API is unreachable at build time, still ship what we have.
  const [properties, posts] = await Promise.all([propertyEntries().catch(() => []), postEntries().catch(() => [])]);

  return [...staticEntries, ...properties, ...posts];
}
