import React from "react";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { ContactUploadDialog, UploadContactsButton } from "./ContactUpload";

describe("contact upload dialog", () => {
  afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
  });

  it("previews the people and saves them into a new group named after the file", async () => {
    const result = { message: "2 added · in the group “Church members”.", created: 2, contact_ids: [7, 8], group: { id: 3, name: "Church members", contacts_count: 2 } };
    vi.stubGlobal("fetch", vi.fn(async () => new Response(JSON.stringify(result), { status: 200 })));
    const onImported = vi.fn();
    const contacts = [
      { email: "ada@example.com", name: "Ada Obi", phone: null, company: null },
      { email: "bola@example.com", name: null, phone: "0803", company: null },
    ];

    render(
      <ContactUploadDialog
        token="gm_x"
        file={{ name: "church_members.csv", read: { contacts, withoutEmail: 1 } }}
        groups={[{ id: 1, name: "Customers", contacts_count: 40 }]}
        onClose={vi.fn()}
        onImported={onImported}
        onSessionError={vi.fn()}
      />,
    );
    expect(screen.getByText(/1 row without an email address skipped/)).toBeTruthy();
    expect(screen.getByText("ada@example.com")).toBeTruthy();
    expect((screen.getByLabelText("New group name") as HTMLInputElement).value).toBe("church members");
    fireEvent.change(screen.getByLabelText("New group name"), { target: { value: "Church members" } });

    fireEvent.click(screen.getByRole("button", { name: /Add 2 contacts/ }));
    await vi.waitFor(() => expect(onImported).toHaveBeenCalledWith(result, true));
    const [url, init] = (fetch as unknown as { mock: { calls: Array<[string, RequestInit]> } }).mock.calls[0];
    expect(url).toContain("/contacts/import");
    expect(JSON.parse(String(init.body))).toEqual({ contacts, group_id: null, group_name: "Church members" });
  });

  it("reads an Excel file through the server and finds the email and name columns", async () => {
    const rows = [["Full Name", "E-mail", "Mobile"], ["Ada Obi", "ada@example.com", "8031234567"], ["Tolu Ade", "tolu@example.com"]];
    vi.stubGlobal("fetch", vi.fn(async () => new Response(JSON.stringify({ rows, truncated: false }), { status: 200 })));
    const onPicked = vi.fn();
    render(<UploadContactsButton token="gm_x" onPicked={onPicked} />);

    const input = screen.getByLabelText("Upload a contact list") as HTMLInputElement;
    expect(input.accept).toContain(".xls");
    fireEvent.change(input, { target: { files: [new File(["binary"], "leads.xls", { type: "application/vnd.ms-excel" })] } });

    await vi.waitFor(() => expect(onPicked).toHaveBeenCalled());
    const [url, init] = (fetch as unknown as { mock: { calls: Array<[string, RequestInit]> } }).mock.calls[0];
    expect(url).toContain("/contacts/read-file");
    expect(init.body).toBeInstanceOf(FormData);
    expect(onPicked.mock.calls[0][0].name).toBe("leads.xls");
    expect(onPicked.mock.calls[0][0].read.contacts.map((c: { email: string; name: string | null }) => [c.email, c.name])).toEqual([["ada@example.com", "Ada Obi"], ["tolu@example.com", "Tolu Ade"]]);
  });

  it("says up front when a file has more people than one upload can add", () => {
    const contacts = Array.from({ length: 10001 }, (_, i) => ({ email: `p${i}@example.com`, name: null, phone: null, company: null }));
    render(<ContactUploadDialog token="gm_x" file={{ name: "big.xlsx", read: { contacts, withoutEmail: 0 } }} groups={[]} onClose={vi.fn()} onImported={vi.fn()} onSessionError={vi.fn()} />);
    expect(screen.getByRole("alert").textContent).toMatch(/10,001 people\. One upload can add up to 10,000/);
    expect((screen.getByRole("button", { name: /Add 10,001 contacts/ }) as HTMLButtonElement).disabled).toBe(true);
  });
});
