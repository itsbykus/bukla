import { describe, expect, it } from "vitest";
import { checkSlug } from "../src/slug";

describe("checkSlug", () => {
  it("lowercases and trims a valid name", () => {
    expect(checkSlug("Kadir-Berber ")).toEqual({ ok: true, slug: "kadir-berber" });
  });

  it("accepts exactly 40 characters and refuses 2 or 41", () => {
    expect(checkSlug("a".repeat(40))).toEqual({ ok: true, slug: "a".repeat(40) });
    expect(checkSlug("ab")).toEqual({ ok: false, reason: "uzunluk" });
    expect(checkSlug("a".repeat(41))).toEqual({ ok: false, reason: "uzunluk" });
  });

  it.each(["kadir berber", "-kadir", "kadir--berber", "kadır"])("refuses the shape of %s", (raw) => {
    expect(checkSlug(raw)).toEqual({ ok: false, reason: "bicim" });
  });

  it.each(["admin", "www", "sites", "getbukla"])("refuses the reserved name %s", (raw) => {
    expect(checkSlug(raw)).toEqual({ ok: false, reason: "yasakli" });
  });
});
