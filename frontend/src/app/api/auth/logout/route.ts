import { backendFetch, clearAuthCookies } from "@/lib/auth/server";

export async function POST() {
  try {
    await backendFetch("/api/v1/identity/auth/logout", {
      method: "POST",
    });
  } catch {
    // Always clear local cookies even if Laravel is unreachable or token is already invalid.
  }

  await clearAuthCookies();

  return new Response(null, { status: 204 });
}
