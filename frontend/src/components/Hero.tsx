import { Download } from "lucide-react";
import { getTranslations } from "next-intl/server";
import type { Banner } from "@/lib/types";
import HeroCarousel from "./HeroCarousel";
import PhoneMockup from "./PhoneMockup";
import StoreBadges from "./StoreBadges";

/**
 * Falls back to a default branded hero when the admin hasn't uploaded any
 * "بنر الموقع" (web_carousel) banners yet — the section still needs to look
 * finished on a fresh install, not empty.
 */
export default async function Hero({ banners }: { banners: Banner[] }) {
  if (banners.length > 0) {
    return (
      <section className="bg-white pb-6 sm:pb-8">
        <HeroCarousel banners={banners} />
      </section>
    );
  }

  const t = await getTranslations("hero");

  return (
    <section className="overflow-hidden bg-gradient-to-b from-brand-50 to-white">
      <div className="mx-auto grid max-w-7xl items-center gap-10 px-4 py-14 sm:px-6 lg:grid-cols-2 lg:gap-16 lg:px-8 lg:py-20">
        <div className="order-2 text-center lg:order-1 lg:text-right">
          <h1 className="text-4xl leading-tight font-extrabold text-navy-900 sm:text-5xl">
            {t("titleMain")} <span className="text-brand-600">{t("titleHighlight")}</span>
          </h1>
          <p className="mx-auto mt-5 max-w-md text-lg text-navy-500 lg:mx-0">
            {t("subtitle")}
          </p>

          <div className="mt-8 flex flex-col items-center gap-4 sm:flex-row sm:justify-center lg:justify-start">
            <a
              href="#download"
              className="inline-flex items-center gap-2 rounded-full bg-gradient-to-l from-gold-600 to-gold-500 px-7 py-3.5 text-base font-bold text-navy-900 shadow-lg shadow-gold-500/30 transition hover:brightness-105"
            >
              <Download className="h-5 w-5" aria-hidden />
              {t("downloadNow")}
            </a>
          </div>

          <div className="mt-6 flex justify-center lg:justify-start">
            <StoreBadges variant="dark" />
          </div>

          <p className="mt-6 text-sm font-medium text-brand-700">
            {t("tagline")}
          </p>
        </div>

        <div className="order-1 lg:order-2">
          <PhoneMockup />
        </div>
      </div>
    </section>
  );
}
