import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { ClientDomainsPage } from "../pages/ClientPortal";
import { delegationMessage, DomainDnsPage, ttlLabel } from "./DomainDnsPage";

const record = { id: "r1", name: "www", type: "A", content: "203.0.113.5", ttl: 3600, priority: null, proxied: null, locked: false };
const withZone = {
  domain: { id: 5, domain_name: "mysite.com" },
  zone: { managed_by: "naitalk_nameservers", delegation_status: "elsewhere", delegation_checked_at: null, observed_nameservers: [], expected_nameservers: ["ns1.dns.test", "ns2.dns.test"] },
  can_enable: false,
  enable_blocked_reason: null,
  records: [{ ...record, id: "ns", name: "@", type: "NS", content: "ns1.dns.test", locked: true }, record],
};
const noZone = { ...withZone, zone: null, can_enable: true, records: [] };
const nameservers = { can_change: true, reason: null, current: { mode: "basic", hosts: ["launch1.spaceship.net"] }, naitalk_nameservers: ["ns1.dns.test", "ns2.dns.test"] };

const toast = { push: vi.fn() } as never;
let calls: Array<{ method: string; url: string; body: Record<string, unknown> | null }>;

function serve(routes: Record<string, unknown>, status = 200) {
  vi.stubGlobal(
    "fetch",
    vi.fn((url: string, options: RequestInit = {}) => {
      const method = options.method ?? "GET";
      calls.push({ method, url, body: options.body ? JSON.parse(String(options.body)) : null });
      const path = url.replace(/^.*\/api\/v1\/client/, "");
      const body = routes[`${method} ${path}`] ?? routes[path] ?? {};
      return Promise.resolve(new Response(JSON.stringify(body), { status: method === "GET" ? 200 : status }));
    }),
  );
}

const page = () => render(<DomainDnsPage token="t" domainId={5} navigate={vi.fn()} toast={toast} />);
const writes = () => calls.filter((call) => call.method !== "GET");

beforeEach(() => {
  calls = [];
  (toast as { push: ReturnType<typeof vi.fn> }).push.mockClear();
});
afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

describe("Domain DNS page", () => {
  it("says TTLs and delegation in plain words", () => {
    expect(ttlLabel(3600)).toBe("1 hour");
    expect(ttlLabel(77)).toBe("77 seconds");
    expect(delegationMessage("delegated").label).toBe("Working");
    expect(delegationMessage("pending").label).toBe("Not confirmed yet");
  });

  it("lists records, locks the domain's own nameservers and says when records are not live", async () => {
    serve({ "/domains/5/dns": withZone });
    page();

    expect(await screen.findByText("203.0.113.5")).toBeInTheDocument();
    expect(screen.getByText("Pointing elsewhere")).toBeInTheDocument();
    expect(screen.getByText("Managed for you")).toBeInTheDocument();
    expect(screen.queryByLabelText("Delete NS record @")).not.toBeInTheDocument();
  });

  it("adds a record", async () => {
    serve({ "/domains/5/dns": withZone });
    page();

    fireEvent.click(await screen.findByRole("button", { name: /Add record/ }));
    fireEvent.change(screen.getByLabelText("Type"), { target: { value: "MX" } });
    fireEvent.change(screen.getByLabelText("Mail server"), { target: { value: "mail.example.com" } });
    fireEvent.click(screen.getByRole("button", { name: "Save record" }));

    await waitFor(() => expect(writes()).toHaveLength(1));
    expect(writes()[0]).toMatchObject({ method: "POST", body: { type: "MX", name: "@", content: "mail.example.com", ttl: 3600, priority: 10 } });
    await waitFor(() => expect(screen.queryByRole("form")).not.toBeInTheDocument());
  });

  it("keeps the form open with what was typed when the server refuses it", async () => {
    serve({ "/domains/5/dns": withZone, "PUT /domains/5/dns/records/r1": { message: "Enter an IPv4 address." } }, 422);
    page();

    fireEvent.click(await screen.findByLabelText("Edit A record www"));
    fireEvent.change(screen.getByLabelText("IPv4 address"), { target: { value: "nope" } });
    fireEvent.click(screen.getByRole("button", { name: "Save record" }));

    await waitFor(() => expect((toast as { push: ReturnType<typeof vi.fn> }).push).toHaveBeenCalledWith({ type: "error", message: "Enter an IPv4 address." }));
    expect(screen.getByLabelText("IPv4 address")).toHaveValue("nope");
  });

  it("only deletes after the customer confirms", async () => {
    serve({ "/domains/5/dns": withZone });
    const confirm = vi.spyOn(window, "confirm").mockReturnValue(false);
    page();

    fireEvent.click(await screen.findByLabelText("Delete A record www"));
    expect(writes()).toHaveLength(0);

    confirm.mockReturnValue(true);
    fireEvent.click(screen.getByLabelText("Delete A record www"));
    await waitFor(() => expect(writes()[0]).toMatchObject({ method: "DELETE" }));
  });

  it("won't switch to our nameservers before the records exist", async () => {
    serve({ "/domains/5/dns": noZone, "/domains/5/nameservers": nameservers });
    page();

    expect(await screen.findByRole("button", { name: "Turn on DNS" })).toBeInTheDocument();
    fireEvent.click(screen.getByRole("tab", { name: "Nameservers" }));
    expect(await screen.findByRole("button", { name: "Change nameservers" })).toBeDisabled();
  });

  it("sends the customer's own nameservers", async () => {
    serve({ "/domains/5/dns": withZone, "/domains/5/nameservers": nameservers });
    vi.spyOn(window, "confirm").mockReturnValue(true);
    page();

    fireEvent.click(await screen.findByRole("tab", { name: "Nameservers" }));
    fireEvent.click(await screen.findByRole("radio", { name: /Another provider/ }));
    fireEvent.change(screen.getByLabelText("Nameservers, one per line"), { target: { value: "ns1.other.com\nns2.other.com" } });
    fireEvent.click(screen.getByRole("button", { name: "Change nameservers" }));

    await waitFor(() => expect(writes()[0]).toMatchObject({ method: "PUT", body: { mode: "custom", hosts: ["ns1.other.com", "ns2.other.com"] } }));
  });
});

describe("Manage DNS button", () => {
  const domain = { id: 5, domain_name: "mysite.com", status: "active", renewal_history: [], source_label: "", provider_label: "" };

  it.each([true, false])("follows the DNS switch (%s)", async (enabled) => {
    serve({ "/domains": { data: [domain] }, "/dns/status": { enabled } });
    render(<ClientDomainsPage token="t" navigate={vi.fn()} toast={toast} />);

    await screen.findByText("mysite.com");
    if (enabled) expect(await screen.findByRole("button", { name: "Manage DNS" })).toBeInTheDocument();
    else expect(screen.queryByRole("button", { name: "Manage DNS" })).not.toBeInTheDocument();
  });
});
