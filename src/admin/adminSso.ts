import { laravelApi } from "../shared/api";
import { base64Url, buildAuthorizeUrl as buildUrl, isCallbackPath, pkceChallenge, readCallback, type SsoClientConfig } from "../shared/ssoBrowser";

/** The admin app as a NAI TALK sign-in client; the code is swapped for a 12-hour admin token by the API. */

const STORE_KEY = "naitalk_admin_sso";
export const SSO_CALLBACK_PATH = "/admin/sso/callback";

export { base64Url, pkceChallenge };

type AdminSsoConfig = SsoClientConfig & { local_login: "on" | "allowlist" | "off" };

export function loadSsoConfig(): Promise<AdminSsoConfig> {
  return laravelApi<AdminSsoConfig>("/api/v1/auth/sso/config");
}

export function buildAuthorizeUrl(config: SsoClientConfig, storage: Storage = sessionStorage): Promise<string> {
  return buildUrl(config, STORE_KEY, undefined, storage);
}

export async function startAdminSso(): Promise<void> {
  window.location.assign(await buildAuthorizeUrl(await loadSsoConfig()));
}

export function isSsoCallback(location: Location = window.location): boolean {
  return isCallbackPath(SSO_CALLBACK_PATH, location);
}

// One callback is handled once, even if React runs the effect twice (development StrictMode).
const handled = new Map<string, Promise<{ token: string; user: { role: string } }>>();

export function completeAdminSso(search: string, storage: Storage = sessionStorage): Promise<{ token: string; user: { role: string } }> {
  const known = handled.get(search);
  if (known) return known;
  const result = redeem(search, storage);
  handled.set(search, result);
  return result;
}

async function redeem(search: string, storage: Storage): Promise<{ token: string; user: { role: string } }> {
  const { code, code_verifier, nonce } = readCallback(search, STORE_KEY, storage);

  return laravelApi<{ token: string; user: { role: string } }>("/api/v1/auth/sso", undefined, {
    method: "POST",
    body: JSON.stringify({ code, code_verifier, nonce }),
  });
}
