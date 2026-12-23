import { defineConfig } from "e2e";
import { web } from "@e2e-dev/web";
import { postgres } from "./test/e2e/postgres.ts";

export default defineConfig({
  tests: "test/e2e/**/*.e2e.ts",
  services: { postgres },
  targets: [
    {
      name: "chromium",
      engine: web(),
      app: {
        url: "http://127.0.0.1:0",
        command: {
          executable: "php",
          args: ["-S", "127.0.0.1:{port}", "-t", "public", "test/e2e/app.php"],
          env: ({ services }) => ({
            ...services.postgres.app,
            app_baseURL: "http://127.0.0.1:{port}/",
          }),
          startupTimeout: 15_000,
          log: ".e2e/logs/app.log",
        },
      },
    },
  ],
  workers: 1,
  retries: 0,
  timeout: 120_000,
  reporters: ["list", "junit"],
});
