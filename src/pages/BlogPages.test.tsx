import { describe, expect, it } from "vitest";
import { render } from "@testing-library/react";
import { faqFromContent, renderInlineMarkdown } from "./BlogPages";

describe("faqFromContent", () => {
  it("returns nothing when a post has no FAQ section", () => {
    expect(faqFromContent("Intro.\n\n## Something\n\n### Not a FAQ\n\nText.")).toEqual([]);
  });

  it("pairs each ### question with its answer, stops at the next ## heading and strips links and bold", () => {
    const content = [
      "Intro.",
      "## Frequently Asked Questions",
      "### Is SSL the same as HTTPS?",
      "Not **quite**. See [our SSL page](/ssl-certificate).",
      "### Second?",
      "Line one.\n\nLine two.",
      "## Get Started",
      "### Not a question",
      "Buy now.",
    ].join("\n\n");

    expect(faqFromContent(content)).toEqual([
      { question: "Is SSL the same as HTTPS?", answer: "Not quite. See our SSL page." },
      { question: "Second?", answer: "Line one. Line two." },
    ]);
  });
});

describe("renderInlineMarkdown", () => {
  it("makes a bold link a real link, not literal brackets", () => {
    const { container } = render(<p>{renderInlineMarkdown("Our **[business email hosting](/business-email-hosting)**, called **[Green Mail](/green-mail)**.")}</p>);

    const links = Array.from(container.querySelectorAll("strong > a"));
    expect(links.map((a) => [a.textContent, a.getAttribute("href")])).toEqual([
      ["business email hosting", "/business-email-hosting"],
      ["Green Mail", "/green-mail"],
    ]);
    expect(container.textContent).toBe("Our business email hosting, called Green Mail.");
  });

  it("keeps plain bold and plain links working, and opens other sites in a new tab", () => {
    const { container } = render(<p>{renderInlineMarkdown("**Note:** see [docs](https://example.com) or [contact us](/contact).")}</p>);

    expect(container.querySelector("strong")?.textContent).toBe("Note:");
    const [external, internal] = Array.from(container.querySelectorAll("a"));
    expect(external.getAttribute("target")).toBe("_blank");
    expect(internal.getAttribute("target")).toBeNull();
  });
});
