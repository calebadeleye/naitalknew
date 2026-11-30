import { afterEach, describe, expect, it, vi } from "vitest";

const kept = new Map<string, Blob>();
vi.mock("./offline", () => ({
  emailForToken: () => "me@x.test",
  cachedFile: vi.fn(async (email: string, folder: string, uid: number, index: number) => kept.get(`${email}|${folder}|${uid}|${index}`) ?? null),
  saveFile: vi.fn(async (email: string, folder: string, uid: number, index: number, blob: Blob) => void kept.set(`${email}|${folder}|${uid}|${index}`, blob)),
}));
vi.mock("./api", async (original) => ({ ...(await original<typeof import("./api")>()), saveBlob: vi.fn() }));

import { saveBlob } from "./api";
import { downloadFile } from "./FilePreview";

describe("attachments are kept on the device", () => {
  afterEach(() => vi.unstubAllGlobals());

  it("downloads an attachment once, then serves it from the device", async () => {
    const fetchMock = vi.fn(async () => new Response("%PDF-1", { status: 200 }));
    vi.stubGlobal("fetch", fetchMock);
    const file = { folder: "INBOX", uid: 7, index: 0, name: "invoice.pdf", mime: "application/pdf", size: 6 };

    await downloadFile(file, "gm_t");
    await downloadFile(file, "gm_t");

    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(saveBlob).toHaveBeenCalledTimes(2);
    expect(await (vi.mocked(saveBlob).mock.calls[1][0] as Blob).text()).toBe("%PDF-1");
  });
});
