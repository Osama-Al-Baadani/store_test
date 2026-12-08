import type { MetadataRoute } from "next";
import { getAllProducts, getCategories } from "@/lib/api";
import { hasProducts } from "@/lib/category-tree";
import { hreflangAlternates } from "@/lib/i18n-helpers";

const STATIC_PATHS = ["/", "/browse", "/faq", "/contact", "/policies/terms", "/policies/privacy", "/policies/return"];

// Every entry carries ar/en/x-default alternates (via hreflangAlternates,
// the same helper individual pages already use) so Google can discover and
// pair the English version of a page straight from the sitemap, instead of
// only finding it by crawling the language switcher off an already-indexed
// Arabic page — without this, the English site had effectively no indexing
// path of its own.
function withAlternates(siteUrl: string, path: string): Pick<MetadataRoute.Sitemap[number], "url" | "alternates"> {
  const alt = hreflangAlternates(path);
  return {
    url: `${siteUrl}${alt.ar}`,
    alternates: { languages: { ar: `${siteUrl}${alt.ar}`, en: `${siteUrl}${alt.en}` } },
  };
}

// Products are paginated in from the backend rather than requested all at
// once — a growing catalog shouldn't require raising some arbitrary "give me
// everything" limit on the API side. The catalog is already at ~17,400
// active products (confirmed live 2026-11-23) — a previous 50-page/100-per
// cap (5,000 products) was silently truncating it, landing Google's sitemap
// discovery on barely a third of the catalog with no error anywhere. Raising
// perPage instead of just the page count seemed like the obvious fix, but
// 500/page pushed each response past Next's 2MB data-cache-entry limit and
// broke the build outright — 100/page is the size this API is already
// proven to handle cleanly (the merchant feed route uses the same size).
// getAllProducts() fetches those pages concurrently in batches — pulling
// this catalog's ~174 pages one at a time took long enough to blow past
// Next's 60-second static-generation timeout and broke the build outright.
async function allProductUrls(siteUrl: string): Promise<MetadataRoute.Sitemap> {
  const products = await getAllProducts();
  return products.map((p) => ({
    ...withAlternates(siteUrl, `/product/${p.id}`),
    changeFrequency: "daily" as const,
    priority: 0.7,
  }));
}

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const siteUrl = process.env.SITE_URL ?? "http://localhost:3000";

  const [categories, productUrls] = await Promise.all([getCategories(), allProductUrls(siteUrl)]);

  const staticUrls: MetadataRoute.Sitemap = STATIC_PATHS.map((path) => ({
    ...withAlternates(siteUrl, path),
    changeFrequency: path === "/" ? "daily" : "weekly",
    priority: path === "/" ? 1 : 0.5,
  }));

  // Same emptiness rule as nav/browse/homepage (hasProducts walks the whole
  // subtree, not just the category's own count) — an empty category browse
  // URL is a dead end for both a visitor and a crawler.
  const categoryUrls: MetadataRoute.Sitemap = categories
    .filter((c) => hasProducts(categories, c.id))
    .map((c) => ({
      ...withAlternates(siteUrl, `/browse?category=${c.id}`),
      changeFrequency: "daily",
      priority: 0.6,
    }));

  return [...staticUrls, ...categoryUrls, ...productUrls];
}
