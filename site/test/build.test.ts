import { readdirSync, readFileSync, statSync } from "node:fs";
import path from "node:path";
import { describe, expect, it } from "vitest";

const dist = path.join(import.meta.dirname, "..", "dist");
// The key build.mjs writes into the page: whatever wrangler.jsonc holds (test key locally, real key after deploy setup).
const siteKey = JSON.parse(readFileSync(path.join(import.meta.dirname, "..", "wrangler.jsonc"), "utf8").replace(/^\s*\/\/.*$/gm, "")).vars.TURNSTILE_SITE_KEY;
const read = (file: string) => readFileSync(path.join(dist, file), "utf8");

const pages = [
  "index.html",
  "belgeler/index.html",
  ...["sayfani-ac", "hizmet-ve-fiyat", "randevular", "odeme-al", "whatsapp", "alan-adi"].map((g) => `belgeler/${g}/index.html`),
  "destek/index.html",
  "aydinlatma/index.html",
  "404.html",
];

function allFiles(dir: string): string[] {
  return readdirSync(dir).flatMap((name) => {
    const full = path.join(dir, name);
    return statSync(full).isDirectory() ? allFiles(full) : [full];
  });
}

const repo = path.join(import.meta.dirname, "..", "..");
const consent = JSON.parse(readFileSync(path.join(import.meta.dirname, "..", "src", "consent.json"), "utf8"));

describe("built site", () => {
  it("takes the notice version and the theme colour from their single sources", () => {
    expect(read("aydinlatma/index.html")).toContain(`Sürüm: ${consent.version}`);
    const bukla = readFileSync(path.join(repo, "docs/brand/tokens.css"), "utf8").match(/--bukla:\s*(#[0-9a-fA-F]+);/)![1];
    expect(read("index.html")).toContain(`<meta name="theme-color" content="${bukla}">`);
    expect(readFileSync(path.join(import.meta.dirname, "..", "pages", "_layout.html"), "utf8")).not.toMatch(/#[0-9a-fA-F]{6}/);
  });

  it("never shows a stale address check after the field changes", () => {
    const js = read("assets/form.js");
    expect(js).toMatch(/if \(!value\) \{\s*asked = "";/);
    expect(js).toMatch(/asked = value;\s*timer = setTimeout/);
  });

  it.each(pages)("%s has the shared frame", (page) => {
    const html = read(page);
    expect(html).toContain('<html lang="tr">');
    expect(html).toContain('href="/belgeler/"');
    expect(html).toContain('href="/destek/"');
    expect(html).toContain('href="https://github.com/itsbykus/bukla"');
    expect(html).toContain('href="/aydinlatma/"');
    expect(html).toContain('href="https://www.instagram.com/getbukla/"');
    expect(html).not.toContain("{{");
  });

  it("says what Bukla is and when it opens on the home page", () => {
    const html = read("index.html");
    expect(html).toContain("Linkini paylaş, gerisi Bukla'da.");
    expect(html).toContain("2027");
    expect(html).toContain(`data-sitekey="${siteKey}"`);
    expect(html).toContain("<noscript>");
  });

  it("cannot submit without JavaScript, so the email never lands in a URL", () => {
    expect(read("index.html")).toMatch(/<button[^>]*type="submit"[^>]*disabled/);
    expect(read("assets/form.js")).toContain("button.disabled = false;");
  });

  it("moves focus to the result so screen readers announce it", () => {
    expect(read("index.html")).toMatch(/<h2[^>]*tabindex="-1"[^>]*>Adresin ayrıldı/);
    expect(read("assets/form.js")).toContain(".focus()");
  });

  it("shows the example screens on the home page", () => {
    expect(read("index.html")).toMatch(/<img src="\/assets\/cihazlar\.png" width="1600" height="1000" alt="[^"]{40,}"/);
    expect(statSync(path.join(dist, "assets/cihazlar.png")).size).toBeGreaterThan(50_000);
  });

  it("keeps the promises on the support page", () => {
    const html = read("destek/index.html");
    for (const text of ["Fiyatlar açılışta duyurulacak", "14 gün", "destek@getbukla.com", "destek@bykus.tr"]) expect(html).toContain(text);
  });

  it("names the data controller and the transfer abroad", () => {
    const html = read("aydinlatma/index.html");
    for (const text of ["Mithat Kuş", "0537 568 86 89", "destek@bykus.tr", "Cloudflare"]) expect(html).toContain(text);
  });

  it("serves its own fonts, no emoji, no raw colours in its own css", () => {
    for (const file of allFiles(dist).filter((f) => /\.(html|css|js)$/.test(f))) {
      const text = readFileSync(file, "utf8");
      expect(text, file).not.toContain("fonts.googleapis");
      expect(text, file).not.toMatch(/\p{Extended_Pictographic}/u);
    }
    expect(read("assets/site.css")).not.toMatch(/#[0-9a-fA-F]{3,8}\b/);
    expect(statSync(path.join(dist, "fonts/plus-jakarta-sans/plus-jakarta-sans-latin-wght-normal.woff2")).size).toBeGreaterThan(0);
  });
});
