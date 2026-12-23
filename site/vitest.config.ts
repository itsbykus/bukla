import path from "node:path";
import { cloudflareTest, readD1Migrations } from "@cloudflare/vitest-plugin";
import { defineConfig } from "vitest/config";

export default defineConfig(async () => {
  const migrations = await readD1Migrations(path.join(import.meta.dirname, "migrations"));

  return {
    test: {
      projects: [
        {
          // The Worker: runs inside workerd with D1.
          plugins: [
            cloudflareTest({
              wrangler: { configPath: "./wrangler.jsonc" },
              miniflare: {
                // Test-only: migrations to apply, and stand-ins for the two secrets.
                bindings: { TEST_MIGRATIONS: migrations, TURNSTILE_SECRET: "test-secret", RATE_SALT: "test-salt" },
              },
            }),
          ],
          test: { name: "worker", include: ["test/**/*.test.ts"], exclude: ["test/build.test.ts"], setupFiles: ["./test/apply-migrations.ts"] },
        },
        // The built pages in dist/: plain files, read with Node.
        { test: { name: "build", environment: "node", include: ["test/build.test.ts"] } },
      ],
    },
  };
});
