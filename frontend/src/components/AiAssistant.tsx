"use client";

import { useEffect, useRef, useState } from "react";
import { Send, Sparkles, X } from "lucide-react";
import { useTranslations } from "next-intl";
import { Link } from "@/i18n/navigation";
import type { AiAssistantMessage, AiAssistantResponse, Product } from "@/lib/types";
import ProductCard from "./ProductCard";

type ChatTurn = {
  role: "user" | "assistant";
  content: string;
  products?: Product[];
  category?: { id: number; name: string; name_en: string | null; slug: string } | null;
};

const STORAGE_KEY = "ai-assistant-chat";
// "تحفظ بس مدة قليلة" — مو تخزين دائم ولا بدون حفظ إطلاقاً: نافذة منزلقة
// (كل فتح/تحديث يجدّد الوقت) حتى ما تتراكم محادثات قديمة منسية بالمتصفح.
const TTL_MS = 30 * 60 * 1000;

/** "اسألني" — يفهم وصف منتج (مو بالضرورة اسمه) أو طلب تصفح فئة، ويرجّع
 * نتائج حقيقية من نفس الكتالوج عبر /api/ai-assistant → ecostore-panel's
 * AiAssistantController. المحادثة تُحفظ بـlocalStorage (نافذة TTL_MS فقط)
 * حتى ما تنمسح لو العميل سكّر الدردشة أو انتقل بين الصفحات، وتاريخها
 * يُعاد إرساله كاملاً مع كل رسالة جديدة — مافيه حالة محفوظة بالسيرفر. */
export default function AiAssistant({ locale }: { locale: string }) {
  const t = useTranslations("aiAssistant");
  const [open, setOpen] = useState(false);
  const [turns, setTurns] = useState<ChatTurn[]>([]);
  const [input, setInput] = useState("");
  const [loading, setLoading] = useState(false);
  const scrollRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      if (!raw) return;
      const parsed = JSON.parse(raw) as { turns: ChatTurn[]; savedAt: number };
      if (Date.now() - parsed.savedAt < TTL_MS) {
        setTurns(parsed.turns);
      } else {
        localStorage.removeItem(STORAGE_KEY);
      }
    } catch {
      // تخزين محظور (وضع التصفح الخاص مثلاً) — تجاهل، الدردشة تشتغل بدونه.
    }
  }, []);

  useEffect(() => {
    try {
      if (turns.length > 0) {
        localStorage.setItem(STORAGE_KEY, JSON.stringify({ turns, savedAt: Date.now() }));
      }
    } catch {
      // نفس الشي — تجاهل أي فشل بالحفظ.
    }
  }, [turns]);

  useEffect(() => {
    scrollRef.current?.scrollTo({ top: scrollRef.current.scrollHeight, behavior: "smooth" });
  }, [turns, loading]);

  async function send() {
    const message = input.trim();
    if (!message || loading) return;
    setInput("");
    const history: AiAssistantMessage[] = turns.map((turn) => ({ role: turn.role, content: turn.content }));
    setTurns((prev) => [...prev, { role: "user", content: message }]);
    setLoading(true);

    try {
      const res = await fetch("/api/ai-assistant", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ message, history }),
      });
      const data = (await res.json()) as AiAssistantResponse & { message?: string };
      if (!res.ok) throw new Error(data.message ?? "error");
      setTurns((prev) => [...prev, { role: "assistant", content: data.reply, products: data.products, category: data.category }]);
    } catch {
      setTurns((prev) => [...prev, { role: "assistant", content: t("errorMessage") }]);
    } finally {
      setLoading(false);
    }
  }

  return (
    <>
      {/* h-10 w-10 (40px) — كانت h-7 (28px)، أصغر من أدنى حجم موصى به
          لهدف لمس على الجوال (44px تقريباً) وسهل إخطاؤه بالإصبع الحقيقي
          حتى لو ينجح الضغط المبرمج بدقة بالاختبار الآلي. */}
      <button
        type="button"
        onClick={() => setOpen(true)}
        className="absolute top-1/2 left-1.5 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full bg-brand-500 text-white transition hover:bg-brand-600 active:scale-95"
        aria-label={t("buttonLabel")}
        title={t("buttonLabel")}
      >
        <Sparkles className="h-5 w-5" aria-hidden />
      </button>

      {open && (
        // bottom-[...] يرفع الدردشة كاملة فوق MobileBottomNav (شريط التبويبات
        // الثابت تحت بـz-40) على الجوال — كان ارتفاع الدردشة يمتد لين آخر
        // الشاشة فيتغطى زر الإرسال بشريط التبويبات. 4rem ≈ ارتفاع الشريط +
        // safe-area-inset-bottom لأجهزة فيها خط سفلي (home indicator).
        // md:bottom-0 يرجّعها لكل الشاشة بسطح المكتب (ما فيه شريط تبويبات).
        <div className="fixed inset-x-0 top-0 z-50 flex bottom-[calc(4rem+env(safe-area-inset-bottom,0px))] md:bottom-0">
          <div className="absolute inset-0 bg-navy-900/40" onClick={() => setOpen(false)} />
          <div className="relative me-auto ms-0 flex h-full w-[90vw] max-w-md flex-col bg-white shadow-xl">
            <div className="flex items-center justify-between border-b border-navy-900/8 p-4">
              <div>
                <div className="flex items-center gap-2 font-extrabold text-navy-900">
                  <Sparkles className="h-4 w-4 text-brand-500" aria-hidden />
                  {t("title")}
                </div>
                <p className="mt-0.5 text-xs text-navy-500">{t("subtitle")}</p>
              </div>
              <button
                type="button"
                onClick={() => setOpen(false)}
                className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-navy-500 hover:bg-navy-900/5"
                aria-label={t("buttonLabel")}
              >
                <X className="h-5 w-5" aria-hidden />
              </button>
            </div>

            <div ref={scrollRef} className="flex-1 space-y-4 overflow-y-auto p-4">
              <div className="max-w-[85%] rounded-2xl rounded-ss-sm bg-navy-900/5 p-3 text-sm text-navy-700">
                {t("welcomeMessage")}
              </div>

              {turns.map((turn, i) => (
                <div key={i}>
                  <div className={turn.role === "user" ? "flex justify-end" : "flex justify-start"}>
                    <div
                      className={
                        turn.role === "user"
                          ? "max-w-[85%] rounded-2xl rounded-se-sm bg-brand-500 p-3 text-sm text-white"
                          : "max-w-[85%] rounded-2xl rounded-ss-sm bg-navy-900/5 p-3 text-sm text-navy-700"
                      }
                    >
                      {turn.content}
                      {turn.category && (
                        <Link
                          href={`/browse?category=${turn.category.id}`}
                          onClick={() => setOpen(false)}
                          className="mt-2 block text-xs font-bold text-brand-600 underline"
                        >
                          {t("viewCategory")}
                        </Link>
                      )}
                    </div>
                  </div>

                  {turn.products && turn.products.length > 0 && (
                    <div className="mt-3 grid grid-cols-2 gap-3">
                      {turn.products.slice(0, 6).map((p) => (
                        <ProductCard key={p.id} product={p} locale={locale} />
                      ))}
                    </div>
                  )}
                </div>
              ))}

              {loading && (
                <div className="max-w-[85%] rounded-2xl rounded-ss-sm bg-navy-900/5 p-3 text-sm text-navy-400">
                  {t("thinking")}
                </div>
              )}
            </div>

            <form
              onSubmit={(e) => {
                e.preventDefault();
                send();
              }}
              className="flex items-center gap-2 border-t border-navy-900/8 p-3"
            >
              <input
                type="text"
                value={input}
                onChange={(e) => setInput(e.target.value)}
                placeholder={t("placeholder")}
                className="flex-1 rounded-full border border-black/10 bg-navy-900/[0.03] px-4 py-2.5 text-sm text-navy-900 outline-none focus:ring-2 focus:ring-navy-900/15"
              />
              <button
                type="submit"
                disabled={loading || !input.trim()}
                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-500 text-white transition hover:bg-brand-600 disabled:opacity-40"
                aria-label={t("send")}
              >
                <Send className="h-4 w-4" aria-hidden />
              </button>
            </form>
          </div>
        </div>
      )}
    </>
  );
}
