import consent from "./consent.json";
import { claimSlot, releaseSlot } from "./limit";
import { checkSlug } from "./slug";
import { verifyTurnstile } from "./turnstile";

/** The notice version the visitor agreed to; build.mjs writes the same value into the notice page. */
export const CONSENT_VERSION = consent.version;

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const json = (body: unknown, status = 200) => Response.json(body, { status });

export async function checkName(raw: string, env: Env): Promise<Response> {
  const check = checkSlug(raw);
  if (!check.ok) return json({ durum: "gecersiz", neden: check.reason });
  const taken = await env.DB.prepare("SELECT 1 FROM reservations WHERE slug = ?").bind(check.slug).first();

  return json({ durum: taken ? "alinmis" : "uygun" });
}

type Form = { ad: string; eposta: string; onay: boolean; turnstile: string };

function isForm(body: unknown): body is Form {
  const b = body as Partial<Form> | null;
  return typeof b === "object" && b !== null && typeof b.ad === "string" && typeof b.eposta === "string"
    && typeof b.onay === "boolean" && typeof b.turnstile === "string";
}

export async function reserve(request: Request, env: Env, now = new Date()): Promise<Response> {
  // Without these every visitor would be refused as a robot, or hashed with a guessable salt.
  if (!env.TURNSTILE_SECRET || !env.RATE_SALT) return json({ hata: "hazir_degil" }, 503);
  const body: unknown = await request.json().catch(() => null);
  if (!isForm(body)) return json({ hata: "bozuk_istek" }, 400);

  const name = checkSlug(body.ad);
  if (!name.ok) return json({ hata: "gecersiz_ad" }, 400);
  const email = body.eposta.trim().toLowerCase();
  if (email.length > 254 || !EMAIL.test(email)) return json({ hata: "gecersiz_eposta" }, 400);
  if (!body.onay) return json({ hata: "onay_yok" }, 400);

  const ip = request.headers.get("CF-Connecting-IP");
  if (!(await verifyTurnstile(body.turnstile, env.TURNSTILE_SECRET, ip))) return json({ hata: "robot" }, 400);
  if (!(await claimSlot(env.DB, ip ?? "", env.RATE_SALT, now))) return json({ hata: "sinir" }, 429);

  const at = now.toISOString();
  try {
    // The UNIQUE index decides a race between two requests for the same name.
    await env.DB.prepare("INSERT INTO reservations (slug, email, consent_version, consented_at, created_at) VALUES (?, ?, ?, ?, ?)")
      .bind(name.slug, email, CONSENT_VERSION, at, at)
      .run();
  } catch (e) {
    await releaseSlot(env.DB, ip ?? "", env.RATE_SALT, now);
    if (String(e).includes("UNIQUE constraint failed")) return json({ hata: "alinmis" }, 409);
    throw e;
  }

  return json({ ad: name.slug, adres: `${name.slug}.bukla.app` }, 201);
}
