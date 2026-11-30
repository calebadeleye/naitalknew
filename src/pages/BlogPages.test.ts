import { describe, expect, it } from "vitest";
import { faqFromContent } from "./BlogPages";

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
