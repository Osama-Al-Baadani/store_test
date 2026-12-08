"use client";

import Image from "next/image";
import { useEffect, useState } from "react";
import { ChevronDown, Download, Package, PackageX } from "lucide-react";
import { useLocale, useTranslations } from "next-intl";
import { useRouter } from "@/i18n/navigation";
import { useAuth } from "@/lib/auth-context";
import { bundleLabel } from "@/lib/format";
import InvoiceModal from "./InvoiceModal";
import SarPrice from "./SarPrice";
import type { NativeOrder } from "@/lib/types";

// Mirrors the admin panel's Order::deliveryStatusOptions() exactly — this is
// the fulfillment stage, set by an admin from the Filament order page.
// delivery_status is null until an admin acts on the order for the first
// time, so it isn't "no status" — it just means the order hasn't moved past
// its initial "pending" stage yet. Keys only here; display text comes from
// the ordersView.status* translations below.
const DELIVERY_STATUS_KEYS: Record<string, string> = {
  pending: "statusPending",
  confirmed: "statusConfirmed",
  preparing: "statusPreparing",
  shipped: "statusShipped",
  delivered: "statusDelivered",
  cancelled: "statusCancelled",
};

// payment_method / status — separate from the line above, this only says
// how the order is being paid, not how far along it is.
const PAYMENT_KEYS: Record<string, string> = {
  cod: "paymentCod",
  card: "paymentCard",
};

export default function OrdersView() {
  const t = useTranslations("ordersView");
  const tCheckout = useTranslations("checkout");
  const locale = useLocale();
  const router = useRouter();
  const { customer, authToken, hydrated, isLoggedIn } = useAuth();

  const [orders, setOrders] = useState<NativeOrder[] | null>(null);
  const [invoiceOrder, setInvoiceOrder] = useState<NativeOrder | null>(null);
  // Orders can carry many line items (groceries, bundles...) — collapsed by
  // default so the list stays scannable, expanded per-order on demand.
  const [expandedOrders, setExpandedOrders] = useState<Set<number>>(new Set());
  const COLLAPSED_ITEM_COUNT = 2;

  function toggleExpanded(orderId: number) {
    setExpandedOrders((prev) => {
      const next = new Set(prev);
      if (next.has(orderId)) next.delete(orderId);
      else next.add(orderId);
      return next;
    });
  }

  useEffect(() => {
    if (hydrated && !isLoggedIn) router.replace("/login");
  }, [hydrated, isLoggedIn, router]);

  useEffect(() => {
    if (!customer) return;
    fetch(`/api/account/orders?phone=${encodeURIComponent(customer.phone)}`, {
      headers: authToken ? { Authorization: `Bearer ${authToken}` } : undefined,
    })
      .then((r) => r.json())
      .then((data) => setOrders(Array.isArray(data) ? data : []))
      .catch(() => setOrders([]));
  }, [customer, authToken]);

  if (!hydrated || !customer || orders === null) {
    return <div className="py-20 text-center text-navy-400">{t("loading")}</div>;
  }

  if (orders.length === 0) {
    return (
      <div className="rounded-2xl border border-dashed border-navy-900/10 py-16 text-center">
        <Package className="mx-auto mb-3 h-10 w-10 text-navy-300" aria-hidden />
        <p className="font-semibold text-navy-700">{t("noOrdersYet")}</p>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-2xl space-y-3">
      {orders.map((o) => (
        <div key={o.id} className="rounded-2xl border border-navy-900/8 p-4">
          <div className="flex items-center justify-between">
            <span className="font-bold text-navy-900">{t("orderNumber", { number: o.order_number })}</span>
            <span className="text-xs font-bold text-brand-700">
              {DELIVERY_STATUS_KEYS[o.delivery_status ?? "pending"] ? t(DELIVERY_STATUS_KEYS[o.delivery_status ?? "pending"]) : o.delivery_status}
            </span>
          </div>
          <div className="mt-1 flex items-center justify-between">
            {o.created_at && (
              <p className="text-xs text-navy-400">{new Date(o.created_at).toLocaleDateString(locale === "ar" ? "ar-SA" : "en-US")}</p>
            )}
            {o.payment_method && (
              <span className="text-xs text-navy-400">
                {PAYMENT_KEYS[o.payment_method] ? t(PAYMENT_KEYS[o.payment_method]) : o.payment_method}
              </span>
            )}
          </div>

          {/* Products */}
          <div className="mt-3 space-y-2.5 border-t border-navy-900/8 pt-3">
            {(expandedOrders.has(o.id) ? (o.items ?? []) : (o.items ?? []).slice(0, COLLAPSED_ITEM_COUNT)).map((item, i) => {
              const label = bundleLabel(item.bundle_qty);
              return (
                <div key={i} className="flex items-center gap-3">
                  <div className="relative h-12 w-12 shrink-0 overflow-hidden rounded-lg bg-navy-900/[0.03]">
                    {item.image ? (
                      <Image src={item.image} alt={item.name ?? ""} fill sizes="48px" className="object-cover" />
                    ) : (
                      <div className="flex h-full items-center justify-center text-navy-300">
                        <PackageX className="h-4 w-4" aria-hidden />
                      </div>
                    )}
                  </div>
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-semibold text-navy-900">
                      {item.name ?? t("productFallbackName", { id: item.id })}
                    </p>
                    <p className="mt-0.5 text-xs text-navy-400">
                      {item.quantity} × {item.price != null ? <SarPrice amount={item.price} /> : "—"}
                      {label && ` · ${label}`}
                    </p>
                  </div>
                  {item.price != null && (
                    <span className="shrink-0 text-sm font-bold text-navy-900">
                      <SarPrice amount={item.price * item.quantity} />
                    </span>
                  )}
                </div>
              );
            })}
          </div>

          {(o.items?.length ?? 0) > COLLAPSED_ITEM_COUNT && (
            <button
              type="button"
              onClick={() => toggleExpanded(o.id)}
              className="mt-2 flex w-full items-center justify-center gap-1.5 py-1.5 text-xs font-bold text-brand-700 transition hover:text-brand-800"
            >
              <ChevronDown
                className={`h-3.5 w-3.5 transition-transform ${expandedOrders.has(o.id) ? "rotate-180" : ""}`}
                aria-hidden
              />
              {expandedOrders.has(o.id)
                ? t("showLess")
                : t("showMoreCount", { count: (o.items?.length ?? 0) - COLLAPSED_ITEM_COUNT })}
            </button>
          )}

          <div className="mt-3 flex items-center justify-between border-t border-navy-900/8 pt-3">
            <span className="text-sm text-navy-500">{tCheckout("total")}</span>
            <span className="font-extrabold text-navy-900"><SarPrice amount={o.total} /></span>
          </div>

          <button
            type="button"
            onClick={() => setInvoiceOrder(o)}
            className="mt-3 flex w-full items-center justify-center gap-2 rounded-xl border border-navy-900/10 py-2.5 text-sm font-bold text-navy-700 transition hover:bg-navy-900/5"
          >
            <Download className="h-4 w-4" aria-hidden />
            {t("viewReceipt")}
          </button>
        </div>
      ))}

      {invoiceOrder && <InvoiceModal order={invoiceOrder} onClose={() => setInvoiceOrder(null)} />}
    </div>
  );
}
