import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { getAppConfig } from "@/lib/api";
import AccountView from "@/components/AccountView";
import Footer from "@/components/Footer";
import Header from "@/components/Header";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "nav" });
  return { title: t("account") };
}

export default async function AccountPage() {
  const config = await getAppConfig();
  const t = await getTranslations("nav");

  return (
    <>
      <Header />
      <main className="flex-1">
        <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
          <h1 className="mb-6 text-2xl font-extrabold text-navy-900">{t("account")}</h1>
          <AccountView deliveryZones={config.deliveryZones} />
        </div>
      </main>
      <Footer settings={config.storeSettings} />
    </>
  );
}
