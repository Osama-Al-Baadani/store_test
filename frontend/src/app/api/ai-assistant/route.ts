import { NextRequest, NextResponse } from "next/server";
import { backendFetch, BackendError, clientIpFrom } from "@/lib/backend";

export async function POST(req: NextRequest) {
  const body = await req.json().catch(() => null);
  if (!body || typeof body.message !== "string") {
    return NextResponse.json({ message: "message required" }, { status: 422 });
  }

  try {
    const data = await backendFetch("ai-assistant/message", {
      method: "POST",
      revalidate: false,
      clientIp: clientIpFrom(req),
      body: { message: body.message, history: Array.isArray(body.history) ? body.history : [] },
    });
    return NextResponse.json(data);
  } catch (e) {
    if (e instanceof BackendError) {
      return NextResponse.json(e.body ?? { message: e.message }, { status: e.status });
    }
    return NextResponse.json({ message: "تعذّر الرد الآن، حاول مرة ثانية" }, { status: 500 });
  }
}
