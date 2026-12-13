import { clearAuthCookies } from "@/lib/auth/server";
import { NextRequest, NextResponse } from "next/server";

export async function GET(request: NextRequest) {
  await clearAuthCookies();
  return NextResponse.redirect(new URL("/signin", request.url));
}
