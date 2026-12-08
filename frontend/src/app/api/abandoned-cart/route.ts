import { NextRequest, NextResponse } from "next/server";
import { backendFetch, BackendError, bearerFrom } from "@/lib/backend";

export async function POST(req: NextRequest) {
  const body = await req.json();

  try {
    const data = await backendFetch("abandoned-cart", {
      method: "POST",
      body,
      revalidate: false,
      // Proves the phone is the logged-in customer's own — the backend only
      // ever sends a WhatsApp reminder for carts saved this way.
      bearerToken: bearerFrom(req),
    });
    return NextResponse.json(data);
  } catch (e) {
    if (e instanceof BackendError) {
      return NextResponse.json(e.body ?? { message: e.message }, { status: e.status });
    }
    return NextResponse.json({ message: "تعذّر الحفظ" }, { status: 500 });
  }
}
