// Static pages are served from dist/ before this runs; only /api/* reaches the Worker (Task 3).
export default {
  async fetch(): Promise<Response> {
    return new Response("Not found", { status: 404 });
  },
} satisfies ExportedHandler<Env>;
