import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { HostingManagePanel } from "./ClientPortal";

const toast = { push: vi.fn() } as never;

function openWebsiteTab(ssl: Record<string, unknown>) {
  const website = {
    php: { enabled: true },
    ssl: { enabled: true, mode: null, active: false, domain: "example.test", ...ssl },
    proxy: { enabled: false, port: null },
    synced_at: "2026-12-29T10:00:00Z",
  };
  vi.stubGlobal(
    "fetch",
    vi.fn(async (url: string) => {
      const path = String(url).split("/services/1/")[1];
      const body = {
        website,
        manage: { overview: { primary_domain: "example.test", status: "active", plan: "Starter", billing_cycle: "annual" }, usage: null, capabilities: { website_enabled: true }, website: {} },
        mailboxes: { mailboxes: [], limit: 5 },
        databases: { databases: [], limit: 1 },
        "ftp-accounts": { ftp_accounts: [], limit: 1, server_hostname: null },
      }[path];
      return new Response(JSON.stringify(body ?? {}), { status: 200, headers: { "Content-Type": "application/json" } });
    }),
  );
  render(<HostingManagePanel serviceId={1} token="t" navigate={vi.fn()} toast={toast} initialTab="website" />);
}

describe("SSL on the Website tab", () => {
  afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
  });

  it("asks the client to order SSL while free SSL is paused", async () => {
    openWebsiteTab({ free_available: false, free_paused: true });
    expect(await screen.findByRole("link", { name: "Order SSL Certificate" })).toHaveAttribute("href", "/ssl-certificate");
    expect(screen.queryByRole("button", { name: /activate/i })).toBeNull();
  });

  it("lets our team activate a paid order, without calling it free", async () => {
    openWebsiteTab({ free_available: true, free_paused: true });
    expect(await screen.findByRole("button", { name: "Activate SSL" })).toBeInTheDocument();
    expect(screen.queryByText(/free ssl/i)).toBeNull();
  });

  it("offers free SSL again once it is turned back on", async () => {
    openWebsiteTab({ free_available: true, free_paused: false });
    expect(await screen.findByRole("button", { name: "Activate Free SSL" })).toBeInTheDocument();
  });

  it("never calls a client's working certificate free", async () => {
    openWebsiteTab({ mode: "free", active: true, free_available: true, free_paused: true });
    expect(await screen.findByText("Your website is secured with an SSL certificate.")).toBeInTheDocument();
    expect(screen.queryByText(/free ssl/i)).toBeNull();
  });
});
