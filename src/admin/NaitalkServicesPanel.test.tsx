import { render, screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it } from "vitest";
import { NAITALK_SERVICES, NaitalkServicesPanel } from "./NaitalkServicesPanel";

describe("NaitalkServicesPanel", () => {
  afterEach(() => window.history.pushState({}, "", "/"));

  it("lists every service with a way into its admin", () => {
    render(<NaitalkServicesPanel />);
    const list = screen.getByTestId("naitalk-services");
    for (const service of NAITALK_SERVICES) {
      expect(within(list).getByText(service.name)).toBeInTheDocument();
      expect(service.section || service.adminUrl).toBeTruthy();
    }
    const voice = within(list).getByText("NAI TALK Voice").closest("article")!;
    const admin = within(voice).getByRole("link", { name: /open admin/i });
    expect(admin).toHaveAttribute("href", "https://voice.naitalk.com/admin");
    expect(admin).toHaveAttribute("target", "_blank");
  });

  it("opens a service managed in this admin without leaving it", async () => {
    render(<NaitalkServicesPanel />);
    const call = screen.getByText("Naitalk Call").closest("article")!;
    await userEvent.click(within(call).getByRole("button", { name: /open admin/i }));
    expect(window.location.pathname).toBe("/admin/naitalk-call");
  });
});
