import { backendFetch, setAuthCookies } from "@/lib/auth/server";
import type { AuthUser } from "@/lib/auth/types";
import { NextResponse } from "next/server";

interface LoginRequestBody {
  email?: string;
  password?: string;
  keepLoggedIn?: boolean;
}

interface LaravelLoginResponse {
  token?: string;
  user?: AuthUser;
  message?: string;
  code?: string;
  errors?: Record<string, string[]>;
}

export async function POST(request: Request) {
  let body: LoginRequestBody;

  try {
    body = (await request.json()) as LoginRequestBody;
  } catch {
    return NextResponse.json(
      { message: "Invalid JSON payload." },
      { status: 400 },
    );
  }

  try {
    const upstream = await backendFetch("/api/v1/identity/auth/login", {
      method: "POST",
      body: JSON.stringify({
        email: body.email ?? "",
        password: body.password ?? "",
        device_name: "nextjs-web",
      }),
    });

    const data = (await upstream.json().catch(() => ({}))) as LaravelLoginResponse;

    if (!upstream.ok || !data.token || !data.user) {
      const headers = new Headers();
      const retryAfter = upstream.headers.get("Retry-After");

      if (retryAfter) {
        headers.set("Retry-After", retryAfter);
      }

      return NextResponse.json(data, { status: upstream.status, headers });
    }

    await setAuthCookies(
      data.token,
      data.user.roles,
      Boolean(body.keepLoggedIn),
    );

    return NextResponse.json({ user: data.user }, { status: 200 });
  } catch {
    return NextResponse.json(
      {
        message:
          "Backend API is unreachable. Ensure Laravel is running on port 8000.",
      },
      { status: 503 },
    );
  }
}
