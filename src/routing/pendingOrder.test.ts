import { afterEach, describe, expect, it } from "vitest";
import { consumePendingOrder, pendingOrderPath, savePendingOrder, startDomainOrder } from "./pendingOrder";

afterEach(() => sessionStorage.clear());

describe("a domain chosen before signing in", () => {
  it("is kept and leads back to the search with it filled in", () => {
    savePendingOrder({ plan: "", billing_cycle: "annual", domain: "mybusiness.com.ng" });

    const pending = consumePendingOrder();

    expect(pending?.domain).toBe("mybusiness.com.ng");
    expect(pendingOrderPath(pending!)).toBe("/client/domains/search?domain=mybusiness.com.ng");
    expect(consumePendingOrder()).toBeNull();
  });

  it("is saved by Buy This Domain when signed out", () => {
    try {
      startDomainOrder("mybusiness.com");
    } catch {
      // jsdom can't navigate; the saved order is what matters.
    }

    expect(consumePendingOrder()?.domain).toBe("mybusiness.com");
  });

  it("is not saved when already signed in", () => {
    sessionStorage.setItem("naitalk_laravel_client_token", "token");
    try {
      startDomainOrder("mybusiness.com");
    } catch {
      // jsdom can't navigate.
    }
    sessionStorage.removeItem("naitalk_laravel_client_token");

    expect(consumePendingOrder()).toBeNull();
  });
});

describe("existing pending orders still work", () => {
  it("sends a hosting plan back to the order form", () => {
    savePendingOrder({ plan: "starter", billing_cycle: "annual" });
    expect(pendingOrderPath(consumePendingOrder()!)).toBe("/client/order/hosting?plan=starter");
  });
});
