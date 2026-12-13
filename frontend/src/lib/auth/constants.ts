export const AUTH_TOKEN_COOKIE = "lms_access_token";
export const AUTH_ROLES_COOKIE = "lms_roles";

export function getBackendApiUrl(): string {
  const raw =
    process.env.BACKEND_INTERNAL_URL ??
    process.env.NEXT_PUBLIC_API_URL ??
    "http://127.0.0.1:8000";

  return raw.replace(/\/+$/, "");
}
