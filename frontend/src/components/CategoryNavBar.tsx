"use client";

import { useState } from "react";
import { ChevronDown } from "lucide-react";
import { useTranslations } from "next-intl";
import { childrenOf, hasProducts } from "@/lib/category-tree";
import { localizedName } from "@/lib/i18n-helpers";
import { Link } from "@/i18n/navigation";
import type { Category } from "@/lib/types";

export default function CategoryNavBar({ categories, locale }: { categories: Category[]; locale: string }) {
  const t = useTranslations("nav");
  const [openId, setOpenId] = useState<number | null>(null);
  const roots = childrenOf(categories, 0).filter((c) => hasProducts(categories, c.id));
  if (roots.length === 0) return null;

  return (
    <nav
      className="relative z-30 hidden border-b border-navy-900/8 bg-white md:block"
      onMouseLeave={() => setOpenId(null)}
    >
      <div className="mx-auto flex max-w-7xl items-center gap-5 px-4 py-2.5 text-sm font-semibold text-navy-700 sm:px-6 lg:px-8">
        <Link href="/" className="whitespace-nowrap transition hover:text-brand-700">
          {t("home")}
        </Link>
        <Link href="/browse" className="whitespace-nowrap transition hover:text-brand-700">
          {t("allDepartments")}
        </Link>

        {roots.map((root) => {
          const kids = childrenOf(categories, root.id).filter((c) => hasProducts(categories, c.id));
          return (
            <div key={root.id} className="shrink-0" onMouseEnter={() => setOpenId(root.id)}>
              <Link
                href={`/browse?category=${root.id}`}
                className={`flex items-center gap-1 whitespace-nowrap py-1 transition hover:text-brand-700 ${
                  openId === root.id ? "text-brand-700" : ""
                }`}
              >
                {localizedName(root, locale)}
                {kids.length > 0 && (
                  <ChevronDown className={`h-3.5 w-3.5 transition ${openId === root.id ? "rotate-180" : ""}`} aria-hidden />
                )}
              </Link>
            </div>
          );
        })}
      </div>

      {roots.map((root) => {
        const kids = childrenOf(categories, root.id).filter((c) => hasProducts(categories, c.id));
        if (kids.length === 0 || openId !== root.id) return null;

        return (
          <div
            key={root.id}
            className="absolute inset-x-0 top-full border-b border-navy-900/8 bg-white shadow-lg"
            onMouseEnter={() => setOpenId(root.id)}
          >
            <div className="mx-auto grid max-w-7xl grid-cols-2 gap-6 px-4 py-6 sm:px-6 md:grid-cols-4 lg:grid-cols-6 lg:px-8">
              {kids.map((kid) => {
                const grandkids = childrenOf(categories, kid.id).filter((c) => hasProducts(categories, c.id));
                return (
                  <div key={kid.id}>
                    <Link
                      href={`/browse?category=${kid.id}`}
                      className="mb-2 block font-bold text-navy-900 transition hover:text-brand-700"
                    >
                      {localizedName(kid, locale)}
                    </Link>
                    <ul className="space-y-1.5 text-sm text-navy-500">
                      {grandkids.map((gk) => (
                        <li key={gk.id}>
                          <Link href={`/browse?category=${gk.id}`} className="transition hover:text-brand-700">
                            {localizedName(gk, locale)}
                          </Link>
                        </li>
                      ))}
                    </ul>
                  </div>
                );
              })}
            </div>
          </div>
        );
      })}
    </nav>
  );
}
