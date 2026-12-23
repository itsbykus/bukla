import rules from "./slug-rules.json";

/** Why a name cannot be reserved: the app's own rules (App\Tenancy\SlugGenerator), mirrored in slug-rules.json. */
export type SlugReason = "bicim" | "uzunluk" | "yasakli";

export type SlugCheck = { ok: true; slug: string } | { ok: false; reason: SlugReason };

const pattern = new RegExp(rules.pattern);
const reserved = new Set(rules.reserved);

export function checkSlug(raw: string): SlugCheck {
  const slug = raw.trim().toLowerCase();
  if (slug.length < rules.minLength || slug.length > rules.maxLength) return { ok: false, reason: "uzunluk" };
  if (!pattern.test(slug)) return { ok: false, reason: "bicim" };
  if (reserved.has(slug)) return { ok: false, reason: "yasakli" };

  return { ok: true, slug };
}
