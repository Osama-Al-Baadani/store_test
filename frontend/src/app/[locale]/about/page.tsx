import type { Metadata } from "next";
import { BadgePercent, HeartHandshake, ShieldCheck, Truck } from "lucide-react";
import { getTranslations } from "next-intl/server";
import { getAppConfig } from "@/lib/api";
import Footer from "@/components/Footer";
import Header from "@/components/Header";
import { hreflangAlternates } from "@/lib/i18n-helpers";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const [t, tFooter] = await Promise.all([
    getTranslations({ locale, namespace: "about" }),
    getTranslations({ locale, namespace: "footer" }),
  ]);
  return {
    title: tFooter("about"),
    description: t("description"),
    alternates: { canonical: "/about", languages: hreflangAlternates("/about") },
  };
}

export default async function AboutPage() {
  const config = await getAppConfig();
  const t = await getTranslations("about");
  const tFooter = await getTranslations("footer");

  const VALUES = [
    { Icon: ShieldCheck, title: t("value1Title"), body: t("value1Body") },
    { Icon: Truck, title: t("value2Title"), body: t("value2Body") },
    { Icon: BadgePercent, title: t("value3Title"), body: t("value3Body") },
    { Icon: HeartHandshake, title: t("value4Title"), body: t("value4Body") },
  ];

  return (
    <>
      <Header />
      <main className="flex-1">
        <div className="mx-auto max-w-4xl px-4 py-14 sm:px-6 lg:px-8">
          <h1 className="text-3xl font-extrabold text-navy-900">{tFooter("about")}</h1>
          <p className="mt-4 leading-8 text-navy-700">{t("body")}</p>

          <div className="mt-12 grid grid-cols-1 gap-6 sm:grid-cols-2">
            {VALUES.map(({ Icon, title, body }) => (
              <div key={title} className="flex gap-4 rounded-2xl border border-navy-900/8 p-5">
                <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-600">
                  <Icon className="h-6 w-6" aria-hidden />
                </span>
                <div>
                  <h3 className="font-bold text-navy-900">{title}</h3>
                  <p className="mt-1 text-sm text-navy-500">{body}</p>
                </div>
              </div>
            ))}
          </div>
        </div>
      </main>
      <Footer settings={config.storeSettings} />
    </>
  );
}
