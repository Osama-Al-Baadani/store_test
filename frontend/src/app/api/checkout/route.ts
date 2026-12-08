import { NextRequest, NextResponse } from "next/server";
import { backendFetch, BackendError } from "@/lib/backend";

/**
 * Thin proxy to Laravel's native (non-WooCommerce) order-creation endpoint.
 * Runs server-side so the request can't be tampered with beyond what a
 * normal client already could, and keeps the shape of this route stable
 * even if the backend's contract shifts.
 */
export async function POST(req: NextRequest) {
  const body = await req.json();
  const origin = process.env.SITE_URL ?? req.nextUrl.origin;

  try {
    const data = await backendFetch<
      | { order_id: number; access_key: string; client_secret: string; public_key: string; amount: number }
      | { order_id: number; access_key: string; payment_method: "cod" }
    >("paymob-orders/create", {
      method: "POST",
      body: { ...body, return_url_base: `${origin}/order-confirmation` },
    });
    return NextResponse.json(data);
  } catch (e) {
    if (e instanceof BackendError) {
      return NextResponse.json(e.body ?? { message: e.message }, { status: e.status });
    }
    return NextResponse.json({ message: "تعذّر إنشاء الطلب" }, { status: 500 });
  }
}
