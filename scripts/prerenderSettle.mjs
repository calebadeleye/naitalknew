/**
 * Whether a page rendered for a prerender snapshot has finished loading:
 * it has an H1 and no "Loading ..." placeholder for an async content block
 * (plan cards, pricing table, post list, FAQ groups, ...) is still showing.
 *
 * Text inside [data-written-content] (blog and knowledge-base article bodies,
 * blog card excerpts) is left out: it is written content, and prose such as "the page
 * was still loading" must not count as a placeholder, or the article is
 * never snapshotted. Word-boundaried so copy like "Uploading proof of
 * payment" doesn't match either.
 */
export function isSettled(rootEl) {
  if (!rootEl.querySelector("h1")) return false;

  const page = rootEl.cloneNode(true);
  page.querySelectorAll("[data-written-content]").forEach((node) => node.remove());

  // Text node by text node: textContent runs neighbouring elements together
  // ("Pricing" + "Loading..." -> "PricingLoading..."), hiding the word.
  const walker = rootEl.ownerDocument.createTreeWalker(page, 4 /* NodeFilter.SHOW_TEXT */);
  for (let node = walker.nextNode(); node; node = walker.nextNode()) {
    if (/\bloading\b/i.test(node.nodeValue || "")) return false;
  }

  return true;
}
