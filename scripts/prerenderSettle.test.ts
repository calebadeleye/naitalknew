import { describe, expect, it } from "vitest";
import { isSettled } from "./prerenderSettle.mjs";

function page(html: string): HTMLElement {
  const root = document.createElement("div");
  root.innerHTML = html;
  return root;
}

describe("isSettled", () => {
  it("waits for an H1", () => {
    expect(isSettled(page("<p>Hello</p>"))).toBe(false);
  });

  it("waits while a Loading placeholder is showing", () => {
    expect(isSettled(page("<h1>Pricing</h1><p>Loading pricing packages...</p>"))).toBe(false);
  });

  it("is settled once content is in, and ignores words like Uploading", () => {
    expect(isSettled(page("<h1>How to pay</h1><p>Uploading proof of payment</p>"))).toBe(true);
  });

  it("ignores 'loading' written in an article body or excerpt", () => {
    const html =
      "<h1>What Is Web Hosting?</h1>" +
      "<div data-written-content><p>You tap the link. Nothing. You wait. Still loading.</p></div>" +
      "<p data-written-content>Before your website even finishes loading.</p>";
    expect(isSettled(page(html))).toBe(true);
  });

  it("still waits for a placeholder outside the article body", () => {
    const html = "<h1>Post</h1><div data-written-content><p>Still loading.</p></div><p>Loading articles...</p>";
    expect(isSettled(page(html))).toBe(false);
  });
});
