import { afterEach, describe, expect, it, vi } from "vitest";
import { base64Url, buildAuthorizeUrl, completeAdminSso, pkceChallenge } from "./adminSso";

const config = {
  authorize_url: "https://www.naitalk.com/api/v1/sso/authorize",
  client_id: "naitalk-admin",
  redirect_uri: "https://www.naitalk.com/admin/sso/callback",
  local_login: "on" as const,
};

afterEach(() => {
  sessionStorage.clear();
  vi.restoreAllMocks();
});

describe("admin NAI TALK sign-in", () => {
  it("computes the RFC 7636 S256 challenge", async () => {
    // RFC 7636 appendix B
    expect(await pkceChallenge("dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk")).toBe("E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM");
    expect(base64Url(new Uint8Array([251, 255]))).toBe("-_8");
  });

  it("builds an authorize URL with PKCE S256, state and nonce", async () => {
    const url = new URL(await buildAuthorizeUrl(config));
    const stored = JSON.parse(sessionStorage.getItem("naitalk_admin_sso") || "{}");

    expect(url.searchParams.get("code_challenge_method")).toBe("S256");
    expect(url.searchParams.get("code_challenge")).toBe(await pkceChallenge(stored.verifier));
    expect(url.searchParams.get("state")).toBe(stored.state);
    expect(url.searchParams.get("nonce")).toBe(stored.nonce);
    expect(url.searchParams.get("redirect_uri")).toBe(config.redirect_uri);
    expect(stored.verifier.length).toBeGreaterThanOrEqual(43);
  });

  it("refuses a callback whose state does not match, without calling the server", async () => {
    await buildAuthorizeUrl(config);
    const fetchSpy = vi.spyOn(globalThis, "fetch");

    await expect(completeAdminSso("?code=abc&state=forged")).rejects.toThrow(/expired|another tab/);
    expect(fetchSpy).not.toHaveBeenCalled();
  });

  it("shows the refusal from the sign-in page", async () => {
    await buildAuthorizeUrl(config);
    const { state } = JSON.parse(sessionStorage.getItem("naitalk_admin_sso") || "{}");

    await expect(completeAdminSso(`?error=access_denied&error_description=No+access&state=${state}`)).rejects.toThrow("No access");
  });

  it("sends code, verifier and nonce once, then forgets them", async () => {
    await buildAuthorizeUrl(config);
    const { state, verifier, nonce } = JSON.parse(sessionStorage.getItem("naitalk_admin_sso") || "{}");
    const fetchSpy = vi.spyOn(globalThis, "fetch").mockResolvedValue(new Response(JSON.stringify({ token: "t", user: { role: "super_admin" } }), { status: 200 }));

    await expect(completeAdminSso(`?code=abc&state=${state}`)).resolves.toMatchObject({ token: "t" });
    expect(JSON.parse(String(fetchSpy.mock.calls[0][1]?.body))).toEqual({ code: "abc", code_verifier: verifier, nonce });
    expect(sessionStorage.getItem("naitalk_admin_sso")).toBeNull();
  });

  it("handles a callback once even if React runs the effect twice", async () => {
    await buildAuthorizeUrl(config);
    const { state } = JSON.parse(sessionStorage.getItem("naitalk_admin_sso") || "{}");
    const fetchSpy = vi.spyOn(globalThis, "fetch").mockResolvedValue(new Response(JSON.stringify({ token: "t", user: { role: "super_admin" } }), { status: 200 }));

    const [first, second] = await Promise.all([completeAdminSso(`?code=twice&state=${state}`), completeAdminSso(`?code=twice&state=${state}`)]);
    expect(first).toEqual(second);
    expect(fetchSpy).toHaveBeenCalledTimes(1);
  });
});
