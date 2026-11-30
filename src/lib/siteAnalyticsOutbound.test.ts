import { afterEach, describe, expect, it, vi } from "vitest";

// Its own file: each trackSiteVisit() in another test file's module copy
// leaves a document click listener behind, which would double-count here.
type Call = { url: string; body: Record<string, unknown> };

function stubFetch() {
  const calls: Call[] = [];
  vi.stubGlobal(
    "fetch",
    vi.fn((url: string, options?: { body?: string }) => {
      calls.push({ url: String(url), body: options?.body ? JSON.parse(options.body) : {} });
      return Promise.resolve({ ok: true, json: () => Promise.resolve({}) });
    }),
  );
  return calls;
}

async function freshTracker() {
  vi.resetModules();
  return import("./siteAnalytics");
}

afterEach(() => vi.unstubAllGlobals());

describe("clicks out to our services on their own sites", () => {
  it("knows which links lead to NaiPay and Voice", async () => {
    const { outboundServiceFor } = await freshTracker();
    expect(outboundServiceFor("https://naipay.naitalk.com")).toBe("naipay");
    expect(outboundServiceFor("https://voice.naitalk.com/docs")).toBe("voice");
    expect(outboundServiceFor("https://www.naitalk.com/web-hosting")).toBeNull();
    expect(outboundServiceFor("/contact")).toBeNull();
  });

  it("records a click on a NaiPay link with the page it came from", async () => {
    const calls = stubFetch();
    const { trackSiteVisit } = await freshTracker();
    trackSiteVisit();

    const link = document.createElement("a");
    link.href = "https://naipay.naitalk.com";
    const inner = document.createElement("span");
    link.appendChild(inner);
    document.body.appendChild(link);
    link.addEventListener("click", (event) => event.preventDefault());
    inner.click();
    link.remove();

    const outbound = calls.filter((call) => call.url.includes("track/event"));
    expect(outbound).toHaveLength(1);
    expect(outbound[0].body).toMatchObject({ funnel: "outbound", event_name: "naipay", properties: { from: window.location.pathname } });
  });
});
