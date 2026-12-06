import { buildAuthorizeUrl, isCallbackPath, readCallback, type SsoClientConfig } from "../shared/ssoBrowser";
import { gm, storeToken } from "./api";

/**
 * GreenMail with NAI TALK sign-in (staff only). "signin" opens every mailbox the person
 * linked; "link" ties the mailbox this tab is signed in to (with its password) to them.
 */

const STORE_KEY = "greenmail_sso";
export const GREENMAIL_SSO_CALLBACK = "/greenmail/sso/callback";

export async function startGreenmailSso(intent: "signin" | "link", mailboxToken = ""): Promise<void> {
  const config = await gm<SsoClientConfig>("/sso/config", "");
  window.location.assign(await buildAuthorizeUrl(config, STORE_KEY, { intent, token: mailboxToken }));
}

export function isGreenmailSsoCallback(location: Location = window.location): boolean {
  return isCallbackPath(GREENMAIL_SSO_CALLBACK, location);
}

/** Finishes the round trip. Returns a message to show and, after a sign-in, the token to open. */
const handled = new Map<string, Promise<{ message: string; openToken: string | null }>>();

/** Handled once per callback, even if React runs the effect twice (development StrictMode). */
export function completeGreenmailSso(search: string, storage: Storage = sessionStorage): Promise<{ message: string; openToken: string | null }> {
  const known = handled.get(search);
  if (known) return known;
  const result = finish(search, storage);
  handled.set(search, result);
  return result;
}

async function finish(search: string, storage: Storage): Promise<{ message: string; openToken: string | null }> {
  const { code, code_verifier, nonce, extra } = readCallback(search, STORE_KEY, storage);
  const body = JSON.stringify({ code, code_verifier, nonce });

  if (extra.intent === "link") {
    const result = await gm<{ message: string }>("/sso/link", extra.token || "", { method: "POST", body });
    return { message: result.message, openToken: extra.token || null };
  }

  const result = await gm<{ accounts: { email: string; token: string }[]; relink: string[] }>("/sso/session", "", { method: "POST", body });
  result.accounts.forEach((account) => storeToken(account.token, false, account.email));

  const parts: string[] = [];
  if (result.accounts.length === 0) {
    parts.push("No mailbox is linked to your NAI TALK sign-in yet. Sign in to a mailbox with its password, then choose “Link to NAI TALK sign-in” in Settings → Security.");
  } else {
    parts.push(`Opened ${result.accounts.map((a) => a.email).join(", ")}.`);
  }
  if (result.relink.length > 0) {
    parts.push(`The password changed for ${result.relink.join(", ")}: sign in with the new password and link again.`);
  }

  return { message: parts.join(" "), openToken: result.accounts[0]?.token ?? null };
}
