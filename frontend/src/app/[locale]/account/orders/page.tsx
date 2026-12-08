import type { Metadata } from "next";
import { getTranslations } from "next-intl/server";
import { getAppConfig } from "@/lib/api";
import Footer from "@/components/Footer";
import Header from "@/components/Header";
import OrdersView from "@/components/OrdersView";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "accountView" });
  return { title: t("myOrders") };
}

export default async function OrdersPage() {
  const { storeSettings } = await getAppConfig();
  const t = await getTranslations("accountView");

  return (
    <>
      <Header />
      <main className="flex-1">
        <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
          <h1 className="mb-6 text-2xl font-extrabold text-navy-900">{t("myOrders")}</h1>
          <OrdersView />
        </div>
      </main>
      <Footer settings={storeSettings} />
    </>
  );
}
