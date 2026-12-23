import { afterEach, describe, expect, it, vi } from "vitest";
import { verifyTurnstile } from "../src/turnstile";

afterEach(() => vi.restoreAllMocks());

describe("verifyTurnstile", () => {
  it("posts secret, token and ip to siteverify and trusts only success: true", async () => {
    const fetchSpy = vi.spyOn(globalThis, "fetch").mockResolvedValue(Response.json({ success: true }));

    expect(await verifyTurnstile("tok", "sec", "203.0.113.5")).toBe(true);
    const [url, init] = fetchSpy.mock.calls[0];
    expect(String(url)).toBe("https://challenges.cloudflare.com/turnstile/v0/siteverify");
    const body = init?.body as FormData;
    expect([body.get("secret"), body.get("response"), body.get("remoteip")]).toEqual(["sec", "tok", "203.0.113.5"]);
    // A hung siteverify must not hold the visitor's request open.
    expect(init?.signal).toBeInstanceOf(AbortSignal);
  });

  it("says no on success: false, a network error or a broken answer", async () => {
    vi.spyOn(globalThis, "fetch").mockResolvedValueOnce(Response.json({ success: false }));
    expect(await verifyTurnstile("tok", "sec", null)).toBe(false);
    vi.spyOn(globalThis, "fetch").mockRejectedValueOnce(new Error("down"));
    expect(await verifyTurnstile("tok", "sec", null)).toBe(false);
    vi.spyOn(globalThis, "fetch").mockResolvedValueOnce(new Response("<html>", { status: 502 }));
    expect(await verifyTurnstile("tok", "sec", null)).toBe(false);
  });
});
