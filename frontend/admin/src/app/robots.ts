import type { MetadataRoute } from "next";
import { SITE_URL } from "@/lib/site";

export default function robots(): MetadataRoute.Robots {
  return {
    rules: {
      userAgent: "*",
      allow: "/",
      // Back office, private links (contracts to sign, stays) and the API.
      disallow: ["/dashboard", "/owner", "/signer/", "/stay-contract/", "/verifier/", "/api/", "/login"],
    },
    sitemap: `${SITE_URL}/sitemap.xml`,
  };
}
