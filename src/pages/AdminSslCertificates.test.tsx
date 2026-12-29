import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, expect, it, vi } from "vitest";
import { AdminSslCertificatesPage } from "./AdminApp";

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

it("shows that free SSL is paused and lets an admin turn it back on", async () => {
  const saved: unknown[] = [];
  vi.stubGlobal(
    "fetch",
    vi.fn(async (url: string, options?: RequestInit) => {
      if (options?.method === "PUT") saved.push(JSON.parse(String(options.body)));
      const body = String(url).includes("free-ssl") ? { enabled: saved.length > 0 } : { data: [] };
      return new Response(JSON.stringify(body), { status: 200, headers: { "Content-Type": "application/json" } });
    }),
  );

  render(<AdminSslCertificatesPage adminToken="t" />);
  await screen.findByText("Free SSL for clients is paused");
  fireEvent.click(screen.getByRole("button", { name: "Turn free SSL on" }));

  await screen.findByText("Free SSL for clients is on");
  expect(saved).toEqual([{ enabled: true }]);
});
