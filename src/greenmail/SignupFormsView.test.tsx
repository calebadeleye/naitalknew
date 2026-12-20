import React from "react";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { SignupForm, SignupFormSubscriber } from "./api";
import { htmlSnippet, serverSnippet, SignupFormsView, subscribersCsv } from "./SignupFormsView";

const form: SignupForm = {
  id: 3,
  key: "gmf_abcdefghijklmnopqrstuvwx",
  title: 'Church "Weekly" <News>',
  group: { id: 9, name: "Newsletter" },
  redirect_url: null,
  allowed_origins: null,
  server_only: false,
  secret: "gms_secretvalue",
  subscribe_url: "https://api.example.com/api/v1/greenmail/forms/gmf_abcdefghijklmnopqrstuvwx/subscribe",
  subscribed_count: 12,
  pending_count: 2,
  created_at: null,
};

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe("sign-up form snippets", () => {
  it("is a plain HTML form posting to the form's address, with the bot trap and an escaped title", () => {
    const html = htmlSnippet(form);
    expect(html).toContain(`action="${form.subscribe_url}" method="post"`);
    expect(html).toContain('name="email" required');
    expect(html).toContain('name="gm_hp"');
    expect(html).toContain("Subscribe to Church &quot;Weekly&quot; &lt;News&gt;");
    expect(html).not.toContain(form.secret);
  });

  it("shows server use with the secret as an environment variable, never the secret itself", () => {
    const example = serverSnippet(form);
    expect(example).toContain("X-Greenmail-Form-Secret: $GREENMAIL_FORM_SECRET");
    expect(example).toContain(form.subscribe_url);
    expect(example).not.toContain(form.secret);
  });
});

describe("SignupFormsView", () => {
  it("lists forms with their counts and hides the secret until asked", async () => {
    vi.stubGlobal("fetch", vi.fn(async (url: string) => new Response(JSON.stringify(url.includes("/signup-forms") ? { forms: [form] } : { contacts: [], groups: [{ id: 9, name: "Newsletter", contacts_count: 12 }], total: 0 }), { status: 200 })));

    render(<SignupFormsView token="gm_test" onSessionError={() => undefined} onBack={() => undefined} />);

    await waitFor(() => expect(screen.getByText(/12 subscribed · 2 waiting to confirm/)).toBeTruthy());
    expect(screen.queryByText("gms_secretvalue")).toBeNull();
    fireEvent.click(screen.getByText("Show secret"));
    expect(screen.getByText("gms_secretvalue")).toBeTruthy();
  });
});

describe("subscriber list", () => {
  const subscribers: SignupFormSubscriber[] = [
    { id: 1, email: "ada@example.com", name: 'Ada "Pastor" Obi', status: "subscribed", requested_at: "2026-12-20T15:43:00Z", confirmed_at: "2026-12-20T15:46:00Z", unsubscribed_at: null },
    { id: 2, email: "bola@example.com", name: "=HYPERLINK(1)", status: "pending", requested_at: "2026-12-20T16:00:00Z", confirmed_at: null, unsubscribed_at: null },
  ];

  it("downloads as CSV with quoting and no spreadsheet formulas", () => {
    const lines = subscribersCsv(subscribers).split("\r\n");
    expect(lines[0]).toBe("Email,Name,Status,Signed up,Unsubscribed");
    expect(lines[1]).toBe('"ada@example.com","Ada ""Pastor"" Obi","Subscribed","20 Dec 2026",""');
    expect(lines[2]).toContain(`"'=HYPERLINK(1)","Waiting to confirm"`);
  });

  it("shows each person with their status when opened", async () => {
    vi.stubGlobal("fetch", vi.fn(async (url: string) => {
      const body = url.includes("/subscribers") ? { subscribers } : url.includes("/signup-forms") ? { forms: [form] } : { contacts: [], groups: [], total: 0 };
      return new Response(JSON.stringify(body), { status: 200 });
    }));

    render(<SignupFormsView token="gm_test" onSessionError={() => undefined} onBack={() => undefined} />);
    fireEvent.click(await screen.findByText("See subscribers (12)"));

    expect(await screen.findByText("ada@example.com")).toBeTruthy();
    expect(screen.getByText("Subscribed")).toBeTruthy();
    expect(screen.getByText("bola@example.com")).toBeTruthy();
    expect(screen.getByText("Waiting to confirm")).toBeTruthy();
  });
});

describe("renaming a list", () => {
  it("saves the new name and shows it", async () => {
    const calls: { url: string; init?: RequestInit }[] = [];
    vi.stubGlobal("fetch", vi.fn(async (url: string, init?: RequestInit) => {
      calls.push({ url, init });
      if (init?.method === "PUT") return new Response(JSON.stringify({ form: { ...form, ...JSON.parse(String(init.body)) } }), { status: 200 });
      return new Response(JSON.stringify(url.includes("/signup-forms") ? { forms: [form] } : { contacts: [], groups: [], total: 0 }), { status: 200 });
    }));

    render(<SignupFormsView token="gm_test" onSessionError={() => undefined} onBack={() => undefined} />);
    fireEvent.click(await screen.findByLabelText(`Rename the list ${form.title}`));
    fireEvent.change(screen.getByLabelText("List name"), { target: { value: "  Redemption Hour Ministries " } });
    fireEvent.click(screen.getByText("Save"));

    expect(await screen.findByText("Redemption Hour Ministries")).toBeTruthy();
    const put = calls.find((c) => c.init?.method === "PUT");
    expect(put?.url).toContain("/signup-forms/3");
    expect(JSON.parse(String(put?.init?.body))).toEqual({ title: "Redemption Hour Ministries" });
  });
});
