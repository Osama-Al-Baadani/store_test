import type { Metadata } from "next";
import { getLocale, getTranslations } from "next-intl/server";
import { getAppConfig, getCategories, getHomeDepartments, getHomeSectionProducts, getHomeSections } from "@/lib/api";
import { hasProducts } from "@/lib/category-tree";
import { localizedName } from "@/lib/i18n-helpers";
import AnnouncementBar from "@/components/AnnouncementBar";
import AppDownloadBanner from "@/components/AppDownloadBanner";
import CategoryGrid, { type DeptItem } from "@/components/CategoryGrid";
import FeaturesRow from "@/components/FeaturesRow";
import Footer from "@/components/Footer";
import GridHero from "@/components/GridHero";
import Header from "@/components/Header";
import HomeSections from "@/components/HomeSections";
import PromoBanner from "@/components/PromoBanner";
import PromoCards from "@/components/PromoCards";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;

  return {
    alternates: {
      canonical: locale === "ar" ? "/" : "/en",
      languages: {
        ar: "/",
        en: "/en",
        "x-default": "/",
      },
    },
  };
}

export default async function Home() {
  const [config, categories, departments, homeSections, locale] = await Promise.all([
    getAppConfig(),
    getCategories(),
    getHomeDepartments(),
    getHomeSections(),
    getLocale(),
  ]);
  const t = await getTranslations("home");
  const tMeta = await getTranslations("meta");
  const { webCarouselBanners, gridTileBanners, gridStackBanners, promoCards, promoBottomCards, storeSettings } = config;

  const sectionsWithProducts = await Promise.all(
    homeSections.map(async (section) => ({
      section,
      products: await getHomeSectionProducts(section, categories),
    })),
  );

  // Same curated-with-fallback rule as the app's home screen: an admin pick
  // from "أيقونات الأقسام" (category or tag, any order) if one exists,
  // otherwise root categories only — never every category flattened
  // together regardless of level.
  const deptItems: DeptItem[] =
    departments.length > 0
      ? departments
        .map((d): DeptItem | null => {
          if (d.source_type === "tag") {
            return { id: d.id, label: d.title || t("tagFallback"), imageUrl: d.image_url, emoji: d.icon, isTag: true };
          }
          const cat = categories.find((c) => c.id === d.id);
          // A category picked here with nothing to show (no products
          // anywhere in its own subtree) would just be a dead end —
          // tags are left as-is since there's no product-count data for
          // them here to check against.
          if (!cat || !hasProducts(categories, cat.id)) return null;
          return { id: cat.id, label: localizedName(cat, locale), imageUrl: cat.image?.src, isTag: false };
        })
        .filter((item): item is DeptItem => item !== null)
      : categories
        .filter((c) => c.parent === 0 && hasProducts(categories, c.id))
        .map((c) => ({ id: c.id, label: localizedName(c, locale), imageUrl: c.image?.src, isTag: false }));

  return (
    <>
      <Header />
      {storeSettings.announcement_active && storeSettings.announcement_text && (
        <AnnouncementBar text={storeSettings.announcement_text} />
      )}
      <main className="flex-1">
        <h1 className="sr-only">{tMeta("defaultTitle")}</h1>
        <GridHero
          webCarouselBanners={webCarouselBanners}
          promoCards={promoCards}
          gridStackBanners={gridStackBanners}
          gridTileBanners={gridTileBanners}
        />
        <CategoryGrid items={deptItems} />
        <HomeSections sections={sectionsWithProducts} />
        <FeaturesRow badges={storeSettings.badges} />
        <AppDownloadBanner />
        <PromoCards cards={promoBottomCards} />
        <PromoBanner />
      </main>
      <Footer settings={storeSettings} />
    </>
  );
}