import { afterEach, describe, expect, it, vi } from "vitest";
import { buildAuthorizeUrl } from "../shared/ssoBrowser";
import { readAccounts } from "./api";
import { completeGreenmailSso } from "./greenmailSso";

const config = { authorize_url: "https://www.naitalk.com/api/v1/sso/authorize", client_id: "greenmail", redirect_uri: "https://www.naitalk.com/greenmail/sso/callback" };

function json(body: unknown, status = 200) {
  return new Response(JSON.stringify(body), { status });
}

afterEach(() => {
  sessionStorage.clear();
  localStorage.clear();
  vi.restoreAllMocks();
});

describe("GreenMail NAI TALK sign-in", () => {
  it("opens every linked mailbox and stores them as accounts", async () => {
    await buildAuthorizeUrl(config, "greenmail_sso", { intent: "signin", token: "" });
    const { state } = JSON.parse(sessionStorage.getItem("greenmail_sso") || "{}");
    vi.spyOn(globalThis, "fetch").mockResolvedValue(json({ accounts: [{ email: "info@naitalk.com", token: "gm_a" }, { email: "billing@naitalk.com", token: "gm_b" }], relink: [] }));

    const result = await completeGreenmailSso(`?code=c&state=${state}`);

    expect(result.openToken).toBe("gm_a");
    expect(readAccounts().map((a) => a.email).sort()).toEqual(["billing@naitalk.com", "info@naitalk.com"]);
  });

  it("links the signed-in mailbox using its own session token", async () => {
    await buildAuthorizeUrl(config, "greenmail_sso", { intent: "link", token: "gm_mailbox" });
    const { state } = JSON.parse(sessionStorage.getItem("greenmail_sso") || "{}");
    const fetchSpy = vi.spyOn(globalThis, "fetch").mockResolvedValue(json({ message: "info@naitalk.com now opens with NAI TALK sign-in." }));

    const result = await completeGreenmailSso(`?code=c&state=${state}`);

    expect(String(fetchSpy.mock.calls[0][0])).toContain("/api/v1/greenmail/sso/link");
    expect(new Headers(fetchSpy.mock.calls[0][1]?.headers).get("X-Greenmail-Token")).toBe("gm_mailbox");
    expect(result.message).toContain("now opens");
  });

  it("tells the person when nothing is linked or a link broke", async () => {
    await buildAuthorizeUrl(config, "greenmail_sso", { intent: "signin", token: "" });
    const { state } = JSON.parse(sessionStorage.getItem("greenmail_sso") || "{}");
    vi.spyOn(globalThis, "fetch").mockResolvedValue(json({ accounts: [], relink: ["info@naitalk.com"] }));

    const result = await completeGreenmailSso(`?code=c&state=${state}`);

    expect(result.openToken).toBeNull();
    expect(result.message).toMatch(/No mailbox is linked/);
    expect(result.message).toMatch(/password changed for info@naitalk.com/);
  });

  it("refuses a forged state without calling the server", async () => {
    await buildAuthorizeUrl(config, "greenmail_sso", { intent: "signin", token: "" });
    const fetchSpy = vi.spyOn(globalThis, "fetch");

    await expect(completeGreenmailSso("?code=c&state=forged")).rejects.toThrow();
    expect(fetchSpy).not.toHaveBeenCalled();
  });
});
