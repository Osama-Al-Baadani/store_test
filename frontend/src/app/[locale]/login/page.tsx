import type { Metadata } from "next";
import { Suspense } from "react";
import { getTranslations } from "next-intl/server";
import { getAppConfig } from "@/lib/api";
import Footer from "@/components/Footer";
import Header from "@/components/Header";
import LoginForm from "@/components/LoginForm";

export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: "login" });
  return { title: t("pageTitle") };
}

export default async function LoginPage() {
  const { storeSettings } = await getAppConfig();
  const t = await getTranslations("login");

  return (
    <>
      <Header />
      <main className="flex-1">
        <div className="mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8">
          <h1 className="mb-1 text-center text-2xl font-extrabold text-navy-900">{t("pageTitle")}</h1>
          <p className="mb-8 text-center text-sm text-navy-500">
            {t("pageSubtitle")}
          </p>
          <Suspense fallback={null}>
            <LoginForm />
          </Suspense>
        </div>
      </main>
      <Footer settings={storeSettings} />
    </>
  );
}
