/**
 * Browser half of NAI TALK sign-in (OpenID Connect authorization code + PKCE),
 * shared by the admin and GreenMail. state, nonce and the PKCE verifier stay
 * in this tab's sessionStorage and are used once.
 */

const MAX_AGE_MS = 10 * 60 * 1000;

export type SsoClientConfig = { authorize_url: string; client_id: string; redirect_uri: string };
type Pending = { state: string; nonce: string; verifier: string; at: number; extra?: Record<string, string> };

export function base64Url(bytes: Uint8Array): string {
  let text = "";
  bytes.forEach((byte) => {
    text += String.fromCharCode(byte);
  });
  return btoa(text).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, "");
}

function randomToken(bytes = 32): string {
  return base64Url(crypto.getRandomValues(new Uint8Array(bytes)));
}

export async function pkceChallenge(verifier: string): Promise<string> {
  const digest = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(verifier));
  return base64Url(new Uint8Array(digest));
}

/** Remembers state/nonce/verifier (plus anything in `extra`) and returns the sign-in page URL. */
export async function buildAuthorizeUrl(config: SsoClientConfig, storeKey: string, extra?: Record<string, string>, storage: Storage = sessionStorage): Promise<string> {
  const pending: Pending = { state: randomToken(), nonce: randomToken(), verifier: randomToken(48), at: Date.now(), extra };
  storage.setItem(storeKey, JSON.stringify(pending));

  const params = new URLSearchParams({
    response_type: "code",
    client_id: config.client_id,
    redirect_uri: config.redirect_uri,
    scope: "openid email profile",
    state: pending.state,
    nonce: pending.nonce,
    code_challenge: await pkceChallenge(pending.verifier),
    code_challenge_method: "S256",
  });

  return `${config.authorize_url}?${params.toString()}`;
}

/**
 * Reads the callback query. Throws a readable message on any problem; a state that
 * doesn't match is refused before anything is sent to the server.
 */
export function readCallback(search: string, storeKey: string, storage: Storage = sessionStorage): { code: string; code_verifier: string; nonce: string; extra: Record<string, string> } {
  const params = new URLSearchParams(search);
  const raw = storage.getItem(storeKey);
  storage.removeItem(storeKey);
  const pending: Pending | null = raw ? JSON.parse(raw) : null;

  if (!pending || Date.now() - pending.at > MAX_AGE_MS || !params.get("state") || params.get("state") !== pending.state) {
    throw new Error("Sign-in expired or was started in another tab. Please sign in again.");
  }

  if (params.get("error")) {
    throw new Error(params.get("error_description") || "Sign-in was refused.");
  }

  const code = params.get("code");
  if (!code) {
    throw new Error("Sign-in did not complete. Please sign in again.");
  }

  return { code, code_verifier: pending.verifier, nonce: pending.nonce, extra: pending.extra ?? {} };
}

export function isCallbackPath(path: string, location: Location = window.location): boolean {
  return location.pathname.replace(/\/$/, "") === path;
}
