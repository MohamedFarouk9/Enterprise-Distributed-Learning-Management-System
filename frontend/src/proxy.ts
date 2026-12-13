import { AUTH_ROLES_COOKIE, AUTH_TOKEN_COOKIE } from "@/lib/auth/constants";
import createMiddleware from "next-intl/middleware";
import { type NextRequest, NextResponse } from "next/server";

import { routing } from "./i18n/routing";

const intlMiddleware = createMiddleware(routing);

const AUTH_PATHS = new Set(["/signin", "/signup", "/reset-password"]);

export default function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;
  const token = request.cookies.get(AUTH_TOKEN_COOKIE)?.value;
  const rolesCookie = request.cookies.get(AUTH_ROLES_COOKIE)?.value ?? "";
  const roles = rolesCookie
    .split(",")
    .map((role) => role.trim())
    .filter(Boolean);

  const isAuthPage = AUTH_PATHS.has(pathname);
  const isErrorPage = pathname.startsWith("/error-");

  if (isAuthPage && token) {
    const destination = roles.includes("admin") ? "/admin/users" : "/";
    return NextResponse.redirect(new URL(destination, request.url));
  }

  if (!isAuthPage && !isErrorPage && !token) {
    const signInUrl = new URL("/signin", request.url);
    if (pathname !== "/") {
      signInUrl.searchParams.set("next", pathname);
    }
    return NextResponse.redirect(signInUrl);
  }

  if (pathname.startsWith("/admin") && !roles.includes("admin")) {
    const fallbackUrl = new URL("/", request.url);
    fallbackUrl.searchParams.set("forbidden", "1");
    return NextResponse.redirect(fallbackUrl);
  }

  return intlMiddleware(request);
}

export const config = {
  matcher: ["/((?!api/|_next|_vercel|.*\\..*).*)"],
};
