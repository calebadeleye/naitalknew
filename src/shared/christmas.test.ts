import { describe, expect, it } from "vitest";
import { isChristmasSeason, shouldShowChristmas } from "./christmas";

describe("Christmas season", () => {
  it("runs from 1 December to 6 January and not otherwise", () => {
    expect(isChristmasSeason(new Date(2026, 10, 30))).toBe(false);
    expect(isChristmasSeason(new Date(2026, 11, 1))).toBe(true);
    expect(isChristmasSeason(new Date(2026, 11, 25))).toBe(true);
    expect(isChristmasSeason(new Date(2027, 0, 6))).toBe(true);
    expect(isChristmasSeason(new Date(2027, 0, 7))).toBe(false);
    expect(isChristmasSeason(new Date(2027, 5, 15))).toBe(false);
  });

  it("never shows during the SEO prerender, even in season", () => {
    const december = new Date(2026, 11, 20);
    expect(shouldShowChristmas(december, "Mozilla/5.0 Chrome/120")).toBe(true);
    expect(shouldShowChristmas(december, "Mozilla/5.0 (linux) AppleWebKit/537.36 (KHTML, like Gecko) jsdom/26.1.0")).toBe(false);
  });
});
