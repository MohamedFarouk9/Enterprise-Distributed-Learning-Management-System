import { backendFetch, setAuthCookies } from "@/lib/auth/server";
import type { AuthUser } from "@/lib/auth/types";
import { NextResponse } from "next/server";

interface RegisterRequestBody {
  name?: string;
  email?: string;
  password?: string;
  password_confirmation?: string;
}

interface LaravelRegisterResponse {
  token?: string;
  user?: AuthUser;
  message?: string;
  errors?: Record<string, string[]>;
}

export async function POST(request: Request) {
  let body: RegisterRequestBody;

  try {
    body = (await request.json()) as RegisterRequestBody;
  } catch {
    return NextResponse.json(
      { message: "Invalid JSON payload." },
      { status: 400 },
    );
  }

  try {
    const upstream = await backendFetch("/api/v1/identity/auth/register", {
      method: "POST",
      body: JSON.stringify({
        name: body.name ?? "",
        email: body.email ?? "",
        password: body.password ?? "",
        password_confirmation: body.password_confirmation ?? "",
        device_name: "nextjs-web",
      }),
    });

    const data = (await upstream
      .json()
      .catch(() => ({}))) as LaravelRegisterResponse;

    if (!upstream.ok || !data.token || !data.user) {
      const headers = new Headers();
      const retryAfter = upstream.headers.get("Retry-After");

      if (retryAfter) {
        headers.set("Retry-After", retryAfter);
      }

      return NextResponse.json(data, { status: upstream.status, headers });
    }

    await setAuthCookies(data.token, data.user.roles, false);

    return NextResponse.json({ user: data.user }, { status: 201 });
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
