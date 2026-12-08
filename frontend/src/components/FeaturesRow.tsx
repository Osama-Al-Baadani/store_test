import { getTranslations } from "next-intl/server";
import { BadgePercent, HeartHandshake, ShieldCheck, Truck } from "lucide-react";

const ICONS = [HeartHandshake, BadgePercent, Truck, ShieldCheck];

export default async function FeaturesRow({ badges }: { badges: string[] }) {
  const t = await getTranslations("home");
  // badges comes from an admin-entered (Arabic-only) store setting — no
  // English field exists for it yet, so a custom value still shows Arabic
  // even on the English site. The default (untouched) badges at least have
  // a proper translation.
  const defaultBadges = [t("defaultBadge1"), t("defaultBadge2"), t("defaultBadge3"), t("defaultBadge4")];
  const labels = badges.length === 4 ? badges : defaultBadges;

  return (
    <section className="bg-brand-50/60 py-14">
      <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <h2 className="mb-10 text-center text-2xl font-extrabold text-navy-900 sm:text-3xl">
          {t("whyChooseUsTitle")}
        </h2>
        <div className="grid grid-cols-2 gap-6 sm:grid-cols-4">
          {labels.map((label, i) => {
            const Icon = ICONS[i % ICONS.length];
            return (
              <div key={i} className="flex flex-col items-center gap-3 text-center">
                <span className="flex h-16 w-16 items-center justify-center rounded-full bg-white text-brand-600 shadow-sm">
                  <Icon className="h-7 w-7" aria-hidden />
                </span>
                <span className="text-sm font-bold text-navy-900">{label}</span>
              </div>
            );
          })}
        </div>
      </div>
    </section>
  );
}
