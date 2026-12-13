import { cookies } from "next/headers";
import {
  AUTH_ROLES_COOKIE,
  AUTH_TOKEN_COOKIE,
  getBackendApiUrl,
} from "./constants";
import type { AuthUser } from "./types";

const SEVEN_DAYS_IN_SECONDS = 60 * 60 * 24 * 7;

export async function getServerAuthToken(): Promise<string | null> {
  const cookieStore = await cookies();
  return cookieStore.get(AUTH_TOKEN_COOKIE)?.value ?? null;
}

export async function setAuthCookies(
  token: string,
  roles: string[],
  keepLoggedIn = false,
): Promise<void> {
  const cookieStore = await cookies();
  const isProd = process.env.NODE_ENV === "production";
  const maxAge = keepLoggedIn ? SEVEN_DAYS_IN_SECONDS : undefined;

  cookieStore.set(AUTH_TOKEN_COOKIE, token, {
    httpOnly: true,
    sameSite: "lax",
    secure: isProd,
    path: "/",
    ...(maxAge !== undefined ? { maxAge } : {}),
  });

  cookieStore.set(AUTH_ROLES_COOKIE, roles.join(","), {
    httpOnly: true,
    sameSite: "lax",
    secure: isProd,
    path: "/",
    ...(maxAge !== undefined ? { maxAge } : {}),
  });
}

export async function clearAuthCookies(): Promise<void> {
  const cookieStore = await cookies();
  cookieStore.delete(AUTH_TOKEN_COOKIE);
  cookieStore.delete(AUTH_ROLES_COOKIE);
}

export async function backendFetch(
  path: string,
  init: RequestInit = {},
): Promise<Response> {
  const token = await getServerAuthToken();
  const headers = new Headers(init.headers);

  if (!headers.has("Accept")) {
    headers.set("Accept", "application/json");
  }

  if (init.body && !headers.has("Content-Type")) {
    headers.set("Content-Type", "application/json");
  }

  if (token) {
    headers.set("Authorization", `Bearer ${token}`);
  }

  const normalizedPath = path.startsWith("/") ? path : `/${path}`;

  return fetch(`${getBackendApiUrl()}${normalizedPath}`, {
    ...init,
    headers,
    cache: "no-store",
  });
}

export async function fetchCurrentUser(): Promise<AuthUser | null> {
  const token = await getServerAuthToken();

  if (!token) {
    return null;
  }

  try {
    const response = await backendFetch("/api/v1/identity/auth/me");

    if (!response.ok) {
      return null;
    }

    const payload = (await response.json()) as { user?: AuthUser };
    return payload.user ?? null;
  } catch {
    return null;
  }
}
