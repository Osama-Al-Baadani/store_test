import Image from "next/image";
import { Search } from "lucide-react";
import { Suspense } from "react";
import { getLocale, getTranslations } from "next-intl/server";
import { getAppConfig, getCategories } from "@/lib/api";
import { Link } from "@/i18n/navigation";
import AccountIcon from "./AccountIcon";
import AiAssistant from "./AiAssistant";
import CartIcon from "./CartIcon";
import CategoryNavBar from "./CategoryNavBar";
import FavoriteIcon from "./FavoriteIcon";
import LanguageSwitcher from "./LanguageSwitcher";
import LocationButton from "./LocationButton";
import MobileBottomNav from "./MobileBottomNav";
import MobileCategoriesMenu from "./MobileCategoriesMenu";

export default async function Header() {
  const [{ deliveryZones }, categories, t, tMeta, locale] = await Promise.all([
    getAppConfig(),
    getCategories(),
    getTranslations("nav"),
    getTranslations("meta"),
    getLocale(),
  ]);

  return (
    <>
      <header className="sticky top-0 z-40 shadow-sm">
        <div className="border-b border-black/10 bg-brand-500">
          <div className="mx-auto flex max-w-7xl items-center gap-4 px-4 py-3 sm:px-6 lg:px-8">
            <Link href="/" className="flex shrink-0 items-center gap-2">
              <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-white p-1.5 shadow-sm">
                <Image src="/logo.png" alt={tMeta("brand")} width={32} height={32} priority />
              </span>
              <span className="hidden text-lg font-extrabold text-navy-900 sm:inline">{tMeta("brand")}</span>
            </Link>

            {/* AiAssistant رُفعت لتكون شقيقة لـ<form> لا ابنة له — HTML ما
                يسمح بـ<form> جوّا <form> ثانية، وكانت تخلي Enter بداخل
                محادثة الذكاء الاصطناعي يُرسل نموذج البحث الخارجي (التصفّح
                يرجع للرئيسية فجأة) بدل إرسال رسالة المحادثة نفسها. */}
            <div className="relative order-3 w-full basis-full sm:order-none sm:basis-auto sm:flex-1">
              <form action={locale === "en" ? "/en/browse" : "/browse"} method="get">
                <label className="relative block">
                  <Search
                    className="pointer-events-none absolute top-1/2 right-4 h-5 w-5 -translate-y-1/2 text-navy-300"
                    aria-hidden
                  />
                  <input
                    type="search"
                    name="search"
                    placeholder={t("searchPlaceholder")}
                    className="w-full rounded-full border border-black/5 bg-white py-2.5 pr-12 pl-14 text-base text-navy-900 outline-none transition focus:ring-2 focus:ring-navy-900/15 sm:pr-11 sm:text-sm"
                  />
                </label>
              </form>
              {/* "اسألني" — موضوعة جوّا شريط البحث نفسه عمداً (مو زر عائم
                  منفصل) لأن كل حالات الاستخدام (وصف منتج، تصفح فئة) هي
                  بحث أعمق بالأصل. */}
              <AiAssistant locale={locale} />
            </div>

            <LocationButton deliveryZones={deliveryZones} />
            {/* Mobile moved this into the categories drawer instead — it was
                taking width away from the search box on a screen that's
                already tight. Still here (unchanged) from md: up. */}
            {/* useSearchParams() inside needs its own boundary, or any page
                that renders Header (i.e. every page) fails static prerendering. */}
            <Suspense fallback={null}>
              <div className="hidden md:block">
                <LanguageSwitcher />
              </div>
            </Suspense>
            {/* All-categories drawer — the only way to browse categories on
                mobile, since the hover mega-menu below is desktop-only. */}
            <MobileCategoriesMenu categories={categories} locale={locale} />

            {/* Account/favorites/cart move to the bottom tab bar on mobile —
                repeating them up here too just crowds a narrow header. */}
            <div className="hidden items-center md:flex">
              <AccountIcon />
              <FavoriteIcon />
              <CartIcon />
            </div>
          </div>
        </div>

        <CategoryNavBar categories={categories} locale={locale} />
      </header>

      <MobileBottomNav />
    </>
  );
}
