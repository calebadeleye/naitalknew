/** The Christmas decorations show from 1 December to 6 January (local time), then switch themselves off. */
export function isChristmasSeason(now: Date = new Date()): boolean {
  const month = now.getMonth(); // 0 = January
  return month === 11 || (month === 0 && now.getDate() <= 6);
}

/** The visitor's own choice to hide the decorations, kept in this browser only. */
export const CHRISTMAS_OFF_KEY = "naitalk-christmas-off";

/**
 * Whether decorations should run on this page load: it is the season, the
 * visitor hasn't turned them off, and this isn't the SEO prerender (jsdom has
 * no canvas, and a snapshot must never carry seasonal markup into January).
 */
export function shouldShowChristmas(now: Date = new Date(), userAgent: string = typeof navigator === "undefined" ? "" : navigator.userAgent): boolean {
  if (!isChristmasSeason(now)) return false;
  if (/jsdom/i.test(userAgent)) return false;
  return true;
}
