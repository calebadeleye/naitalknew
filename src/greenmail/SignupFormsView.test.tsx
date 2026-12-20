import React from "react";
import { cleanup, fireEvent, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { SignupForm } from "./api";
import { htmlSnippet, serverSnippet, SignupFormsView } from "./SignupFormsView";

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
