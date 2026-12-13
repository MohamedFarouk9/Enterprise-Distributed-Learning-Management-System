import { backendFetch } from "@/lib/auth/server";
import { NextRequest, NextResponse } from "next/server";

const ALLOWED_PREFIXES = new Set([
  "identity",
  "governance",
  "catalog",
  "learning",
  "authoring",
  "courses",
]);

type RouteContext = {
  params: Promise<{ path: string[] }>;
};

async function proxyToLaravel(
  request: NextRequest,
  context: RouteContext,
): Promise<Response> {
  const { path } = await context.params;

  if (
    path.length === 0 ||
    path.some((segment) => segment === "" || segment === "." || segment === "..")
  ) {
    return NextResponse.json(
      { message: "Invalid API path." },
      { status: 400 },
    );
  }

  if (!ALLOWED_PREFIXES.has(path[0])) {
    return NextResponse.json(
      { message: "Unknown API module." },
      { status: 404 },
    );
  }

  const encodedPath = path.map((segment) => encodeURIComponent(segment)).join("/");
  const query = request.nextUrl.searchParams.toString();
  const targetPath = `/api/v1/${encodedPath}${query ? `?${query}` : ""}`;

  const hasBody = request.method !== "GET" && request.method !== "HEAD";
  const body = hasBody ? await request.text() : undefined;

  try {
    const upstream = await backendFetch(targetPath, {
      method: request.method,
      ...(body !== undefined && body !== "" ? { body } : {}),
    });

    if (upstream.status === 204) {
      return new Response(null, { status: 204 });
    }

    const contentType = upstream.headers.get("content-type") ?? "";

    if (contentType.includes("application/json")) {
      const data = (await upstream.json().catch(() => ({}))) as unknown;
      return NextResponse.json(data, { status: upstream.status });
    }

    const text = await upstream.text();
    return new Response(text, {
      status: upstream.status,
      headers: { "Content-Type": contentType || "text/plain" },
    });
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

export function GET(request: NextRequest, context: RouteContext) {
  return proxyToLaravel(request, context);
}

export function POST(request: NextRequest, context: RouteContext) {
  return proxyToLaravel(request, context);
}

export function PUT(request: NextRequest, context: RouteContext) {
  return proxyToLaravel(request, context);
}

export function PATCH(request: NextRequest, context: RouteContext) {
  return proxyToLaravel(request, context);
}

export function DELETE(request: NextRequest, context: RouteContext) {
  return proxyToLaravel(request, context);
}
