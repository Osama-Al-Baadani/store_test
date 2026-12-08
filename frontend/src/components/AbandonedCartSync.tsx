"use client";

import { useEffect, useRef } from "react";
import { useAuth } from "@/lib/auth-context";
import { useCart } from "@/lib/cart-context";

/**
 * CheckoutForm.tsx already saves an abandoned-cart record at checkout
 * submit (covering someone who started paying and stopped), and
 * OrderStatus.tsx clears it once an order is confirmed — but that only
 * ever catches someone who reached checkout. The larger group who add
 * items and leave without ever opening checkout was invisible, same gap
 * the Flutter app's abandonedCartSyncProvider was built to close there.
 * Mirrors it here: fires any time a logged-in customer has items in
 * their cart, debounced so rapid qty +/- clicks don't spam the server.
 * Checkout requires login on this site (CheckoutForm's own redirect
 * gate), so there's no logged-out/guest case this needs to cover.
 */
export default function AbandonedCartSync() {
  const { items } = useCart();
  const { customer, isLoggedIn, authToken } = useAuth();
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  useEffect(() => {
    if (timer.current) clearTimeout(timer.current);

    timer.current = setTimeout(() => {
      if (!isLoggedIn || !customer?.phone) return;

      if (items.length === 0) {
        fetch(`/api/abandoned-cart/${customer.phone}`, { method: "DELETE" }).catch(() => {});
        return;
      }

      const total = items.reduce((sum, i) => sum + Number(i.product.price) * i.quantity, 0);
      fetch("/api/abandoned-cart", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          ...(authToken ? { Authorization: `Bearer ${authToken}` } : {}),
        },
        body: JSON.stringify({
          name: `${customer.firstName} ${customer.lastName}`.trim(),
          phone: customer.phone,
          total,
          cart_items: items.map((i) => ({
            product_id: i.product.id,
            name: i.product.name,
            sku: i.product.sku,
            qty: i.quantity,
            price: i.product.price,
            image: i.product.images?.[0]?.src ?? null,
          })),
        }),
      }).catch(() => {});
    }, 8000);

    return () => {
      if (timer.current) clearTimeout(timer.current);
    };
  }, [items, isLoggedIn, customer, authToken]);

  return null;
}
