import { createScheduledController } from "cloudflare:test";
import { env, exports } from "cloudflare:workers";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import consent from "../src/consent.json";
import { reserve as reserveWith } from "../src/api";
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
  await env.DB.exec("DELETE FROM reservations; DELETE FROM rate_counts;");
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

describe("GET /api/adres limit", () => {
  it("answers 429 after 60 checks a minute from one visitor", async () => {
    const ask = (ip: string) => worker.fetch(new Request("https://getbukla.com/api/adres/kadirberber", { headers: { "CF-Connecting-IP": ip } }));
    for (let i = 0; i < 60; i++) expect((await ask("192.0.2.10")).status).toBe(200);
    const res = await ask("192.0.2.10");
    expect(res.status).toBe(429);
    expect(await res.json()).toEqual({ hata: "sinir" });
    expect((await ask("192.0.2.11")).status).toBe(200);
  });
});

describe("POST /api/bekleme", () => {
  it("says the service is not ready instead of refusing everyone when a secret is missing", async () => {
    const request = new Request("https://getbukla.com/api/bekleme", { method: "POST", body: JSON.stringify(form()) });
    for (const missing of ["TURNSTILE_SECRET", "RATE_SALT"] as const) {
      const res = await reserveWith(request.clone(), { ...env, [missing]: "" });
      expect(res.status).toBe(503);
      expect(await res.json()).toEqual({ hata: "hazir_degil" });
    }
  });

  it("reserves a free name at once and keeps only email, name and consent", async () => {
    const res = await reserve(form({ ad: " KadirBerber " }));

    expect(res.status).toBe(201);
    expect(await res.json()).toEqual({ ad: "kadirberber", adres: "kadirberber.bukla.app" });
    const row = await env.DB.prepare("SELECT * FROM reservations").first<Record<string, unknown>>();
    expect(row).toMatchObject({ slug: "kadirberber", email: "kadir@example.com", consent_version: consent.version });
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

  it("holds the daily limit under concurrent requests from one visitor", async () => {
    const names = ["bir-salon", "iki-salon", "uc-salon", "dort-salon", "bes-salon", "alti-salon"];
    const statuses = (await Promise.all(names.map((ad) => reserve(form({ ad }))))).map((r) => r.status);
    expect(statuses.filter((s) => s === 201)).toHaveLength(3);
    expect(statuses.filter((s) => s === 429)).toHaveLength(3);
  });

  it("does not count a refused name against the limit", async () => {
    await reserve(form(), "198.51.100.7");
    expect((await reserve(form())).status).toBe(409);
    for (const ad of ["bir-salon", "iki-salon", "uc-salon"]) expect((await reserve(form({ ad }))).status).toBe(201);
  });

  it("counts a whole IPv6 /64 as one visitor", async () => {
    for (const [ad, ip] of [["bir-salon", "2001:db8:1:2::1"], ["iki-salon", "2001:db8:1:2:aaaa::9"], ["uc-salon", "2001:0db8:0001:0002:ffff:ffff:ffff:ffff"]]) {
      expect((await reserve(form({ ad }), ip)).status).toBe(201);
    }
    expect((await reserve(form({ ad: "dort-salon" }), "2001:db8:1:2::77")).status).toBe(429);
    expect((await reserve(form({ ad: "dort-salon" }), "2001:db8:1:3::1")).status).toBe(201);
  });

  it("never stores the visitor's ip", async () => {
    await reserve(form());
    const hit = await env.DB.prepare("SELECT ip_hash FROM rate_counts").first<string>("ip_hash");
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
    await env.DB.prepare("INSERT INTO rate_counts (day, ip_hash, n) VALUES ('2000-01-01', 'old', 1), (?, 'new', 1)").bind(today).run();

    await site.scheduled(createScheduledController({ scheduledTime: Date.now(), cron: "17 3 * * *" }), env);

    const left = await env.DB.prepare("SELECT ip_hash FROM rate_counts").all<{ ip_hash: string }>();
    expect(left.results.map((r) => r.ip_hash)).toEqual(["new"]);
  });
});
