// Builds the static site into dist/: each page in pages/ is placed into pages/_layout.html,
// brand files are copied from the app (docs/brand, resources/css/fonts.css, public/fonts) so values are never retyped.
import { cpSync, mkdirSync, readFileSync, readdirSync, rmSync, statSync, writeFileSync } from "node:fs";
import path from "node:path";

const site = path.join(import.meta.dirname, "..");
const repo = path.join(site, "..");
const dist = path.join(site, "dist");
const pages = path.join(site, "pages");

// wrangler.jsonc: only whole-line // comments are used there.
const wrangler = JSON.parse(readFileSync(path.join(site, "wrangler.jsonc"), "utf8").replace(/^\s*\/\/.*$/gm, ""));
const tokens = readFileSync(path.join(repo, "docs/brand/tokens.css"), "utf8");
const values = {
  turnstile: wrangler.vars.TURNSTILE_SITE_KEY,
  // The notice version the API stores with each consent (src/consent.json).
  onay_surumu: JSON.parse(readFileSync(path.join(site, "src/consent.json"), "utf8")).version,
  // <meta name="theme-color"> cannot use var(--bukla): copy the light-theme value.
  tema: tokens.match(/--bukla:\s*(#[0-9a-fA-F]+);/)[1],
};

rmSync(dist, { recursive: true, force: true });
mkdirSync(path.join(dist, "assets"), { recursive: true });

const layout = readFileSync(path.join(pages, "_layout.html"), "utf8");

/** pages/x.html → dist/x/index.html (index.html and 404.html keep their place). */
function target(rel) {
  const name = path.basename(rel, ".html");
  return name === "index" || rel === "404.html" ? rel : path.join(path.dirname(rel), name, "index.html");
}

/** A page starts with <!-- baslik: … --> and <!-- aciklama: … -->. */
function render(rel) {
  const source = readFileSync(path.join(pages, rel), "utf8");
  const meta = (key) => source.match(new RegExp(`<!--\\s*${key}:\\s*(.*?)\\s*-->`))?.[1] ?? "";
  const body = source.replace(/<!--\s*(baslik|aciklama):.*?-->\s*/g, "");
  // Function replacements: page text may hold "$" patterns that a string replacement would expand.
  const html = layout
    .replaceAll("{{baslik}}", () => meta("baslik"))
    .replaceAll("{{aciklama}}", () => meta("aciklama"))
    .replace("{{icerik}}", () => body)
    .replace(/\{\{(\w+)\}\}/g, (all, key) => values[key] ?? all);
  const out = path.join(dist, target(rel));
  mkdirSync(path.dirname(out), { recursive: true });
  writeFileSync(out, html);
}

function walk(dir, rel = "") {
  for (const name of readdirSync(dir)) {
    const full = path.join(dir, name);
    const r = path.join(rel, name);
    if (statSync(full).isDirectory()) walk(full, r);
    else if (name.endsWith(".html") && !name.startsWith("_")) render(r.split(path.sep).join("/"));
  }
}
walk(pages);

cpSync(path.join(site, "static"), path.join(dist, "assets"), { recursive: true });
cpSync(path.join(repo, "docs/brand/tokens.css"), path.join(dist, "assets/tokens.css"));
cpSync(path.join(repo, "resources/css/fonts.css"), path.join(dist, "assets/fonts.css"));
// The reference components, minus their Google Fonts import (fonts are served from here).
const components = readFileSync(path.join(repo, "docs/brand/referans-bilesenler/bundle.css"), "utf8").replace(/^@import url\([^)]*\);\s*/m, "");
writeFileSync(path.join(dist, "assets/components.css"), components);
cpSync(path.join(repo, "docs/brand/logos/bukla-app-icon.svg"), path.join(dist, "favicon.svg"));
for (const family of ["bricolage-grotesque", "plus-jakarta-sans"]) {
  cpSync(path.join(repo, "public/fonts", family), path.join(dist, "fonts", family), { recursive: true });
}
