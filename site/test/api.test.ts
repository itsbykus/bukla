import { createScheduledController } from "cloudflare:test";
import { env, exports } from "cloudflare:workers";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import site from "../src/index";

const worker = exports.default;

function turnstileSays(success: boolean) {
  vi.spyOn(globalThis, "fetch").mockImplementation(async () => Response.json({ success }));
}

function reserve(body: unknown, ip = "203.0.113.5") {
  return worker.fetch(
    new Request("https://getbukla.com/api/bekleme", {
      method: "POST",
      headers: { "content-type": "application/json", "CF-Connecting-IP": ip },
      body: typeof body === "string" ? body : JSON.stringify(body),
    }),
  );
}

const form = (over: Record<string, unknown> = {}) => ({ ad: "kadirberber", eposta: "Kadir@Example.com ", onay: true, turnstile: "tok", ...over });

async function check(name: string) {
  return (await worker.fetch(`https://getbukla.com/api/adres/${name}`)).json();
}

beforeEach(async () => {
  await env.DB.exec("DELETE FROM reservations; DELETE FROM rate_hits;");
  turnstileSays(true);
});
afterEach(() => vi.restoreAllMocks());

describe("GET /api/adres/:ad", () => {
  it("tells whether a name is free, invalid or taken", async () => {
    expect(await check("kadirberber")).toEqual({ durum: "uygun" });
    expect(await check("admin")).toEqual({ durum: "gecersiz", neden: "yasakli" });
    expect(await check("ab")).toEqual({ durum: "gecersiz", neden: "uzunluk" });
    await reserve(form());
    expect(await check("kadirberber")).toEqual({ durum: "alinmis" });
    expect(await check("KadirBerber")).toEqual({ durum: "alinmis" });
  });
});

describe("POST /api/bekleme", () => {
  it("reserves a free name at once and keeps only email, name and consent", async () => {
    const res = await reserve(form({ ad: " KadirBerber " }));

    expect(res.status).toBe(201);
    expect(await res.json()).toEqual({ ad: "kadirberber", adres: "kadirberber.bukla.app" });
    const row = await env.DB.prepare("SELECT * FROM reservations").first<Record<string, unknown>>();
    expect(row).toMatchObject({ slug: "kadirberber", email: "kadir@example.com", consent_version: "2026-12-23" });
    expect(Object.keys(row!).sort()).toEqual(["consent_version", "consented_at", "created_at", "email", "id", "slug"]);
  });

  it("refuses a taken name", async () => {
    await reserve(form());
    const res = await reserve(form({ eposta: "baska@example.com" }));
    expect(res.status).toBe(409);
    expect(await res.json()).toEqual({ hata: "alinmis" });
  });

  it.each([
    [form({ ad: "admin" }), "gecersiz_ad"],
    [form({ ad: "kadir berber" }), "gecersiz_ad"],
    [form({ eposta: "x" }), "gecersiz_eposta"],
    [form({ eposta: `${"a".repeat(250)}@b.co` }), "gecersiz_eposta"],
    [form({ onay: false }), "onay_yok"],
    [{ ad: "kadirberber" }, "bozuk_istek"],
    ["{not json", "bozuk_istek"],
  ])("answers 400 with a reason, never 500 (%#)", async (body, reason) => {
    const res = await reserve(body);
    expect(res.status).toBe(400);
    expect(await res.json()).toEqual({ hata: reason });
  });

  it("refuses a robot and when Turnstile cannot be reached", async () => {
    turnstileSays(false);
    expect((await reserve(form())).status).toBe(400);
    vi.spyOn(globalThis, "fetch").mockRejectedValue(new Error("down"));
    const res = await reserve(form());
    expect(await res.json()).toEqual({ hata: "robot" });
    expect(await env.DB.prepare("SELECT count(*) AS n FROM reservations").first("n")).toBe(0);
  });

  it("allows three reservations a day per visitor", async () => {
    for (const ad of ["bir-salon", "iki-salon", "uc-salon"]) {
      expect((await reserve(form({ ad }))).status).toBe(201);
    }
    const res = await reserve(form({ ad: "dort-salon" }));
    expect(res.status).toBe(429);
    expect(await res.json()).toEqual({ hata: "sinir" });
    expect((await reserve(form({ ad: "dort-salon" }), "198.51.100.7")).status).toBe(201);
  });

  it("never stores the visitor's ip", async () => {
    await reserve(form());
    const hit = await env.DB.prepare("SELECT ip_hash FROM rate_hits").first<string>("ip_hash");
    expect(hit).toMatch(/^[0-9a-f]{64}$/);
    expect(hit).not.toContain("203.0.113.5");
  });

  it("gives a name to one of two simultaneous requests", async () => {
    const statuses = (await Promise.all([reserve(form()), reserve(form({ eposta: "b@example.com" }), "198.51.100.7")])).map((r) => r.status);
    expect(statuses.sort()).toEqual([201, 409]);
    expect(await env.DB.prepare("SELECT count(*) AS n FROM reservations").first("n")).toBe(1);
  });
});

describe("scheduled cleanup", () => {
  it("drops yesterday's rate counters and keeps today's", async () => {
    const today = new Date().toISOString().slice(0, 10);
    await env.DB.prepare("INSERT INTO rate_hits (day, ip_hash) VALUES ('2000-01-01', 'old'), (?, 'new')").bind(today).run();

    await site.scheduled(createScheduledController({ scheduledTime: Date.now(), cron: "17 3 * * *" }), env);

    const left = await env.DB.prepare("SELECT ip_hash FROM rate_hits").all<{ ip_hash: string }>();
    expect(left.results.map((r) => r.ip_hash)).toEqual(["new"]);
  });
});
