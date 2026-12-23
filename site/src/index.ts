import { checkName, reserve } from "./api";
import { dropOldCounts, visitorKey } from "./limit";

// Static pages are served from dist/ before this runs; only /api/* reaches the Worker (run_worker_first).
export default {
  async fetch(request, env): Promise<Response> {
    const url = new URL(request.url);
    const name = url.pathname.match(/^\/api\/adres\/([^/]+)$/);

    if (request.method === "GET" && name) {
      const { success } = await env.CHECK_LIMITER.limit({ key: visitorKey(request.headers.get("CF-Connecting-IP") ?? "") });
      if (!success) return Response.json({ hata: "sinir" }, { status: 429 });
      let raw: string;
      try {
        raw = decodeURIComponent(name[1]);
      } catch {
        return Response.json({ durum: "gecersiz", neden: "bicim" });
      }
      return checkName(raw, env);
    }
    if (request.method === "POST" && url.pathname === "/api/bekleme") return reserve(request, env);

    return Response.json({ hata: "bulunamadi" }, { status: 404 });
  },

  async scheduled(_controller, env): Promise<void> {
    await dropOldCounts(env.DB, new Date());
  },
} satisfies ExportedHandler<Env>;
