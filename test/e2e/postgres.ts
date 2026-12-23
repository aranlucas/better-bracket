import { execFile } from "node:child_process";
import { randomUUID } from "node:crypto";
import { promisify } from "node:util";
import { PostgreSqlContainer } from "@testcontainers/postgresql";
import { defineService } from "e2e";

// A disposable, migrated and seeded database with one mapped player.
export const postgres = defineService({
  startupTimeout: 180_000, // The first run may pull the image.
  shutdownTimeout: 30_000,
  async *start({ signal }) {
    const container = await new PostgreSqlContainer("mirror.gcr.io/library/postgres:18-alpine")
      .withPassword(randomUUID())
      .start();

    try {
      const app = {
        CI_ENVIRONMENT: "development",
        database_default_hostname: container.getHost(),
        database_default_port: String(container.getPort()),
        database_default_database: container.getDatabase(),
        database_default_username: container.getUsername(),
        database_default_password: container.getPassword(),
      };

      const spark = async (args: string[], input = "") => {
        const running = promisify(execFile)("php", ["test/e2e/app.php", ...args], {
          env: { PATH: process.env["PATH"], ...app },
          signal,
        });

        running.child.stdin?.end(input);
        await running;
      };

      const query = async (sql: string) => {
        const { exitCode, output, stdout } = await container.exec([
          "psql",
          `--username=${container.getUsername()}`,
          `--dbname=${container.getDatabase()}`,
          "-qAtc",
          sql,
        ]);

        if (exitCode !== 0) {
          throw new Error(output);
        }

        return stdout.trim();
      };

      await spark(["migrate", "--all"]);
      await spark(["db:seed", "TournamentSeeder"]);

      const id = await query(
        "INSERT INTO users(email) VALUES ('player@example.test') RETURNING id",
      );

      const members = JSON.stringify([{ id: Number(id), sub: "player" }]);
      await spark(["auth:map", "php://stdin"], members);
      await spark(["auth:map", "php://stdin", "--apply"], members);

      yield {
        app,
        libpq: {
          PGHOST: container.getHost(),
          PGPORT: String(container.getPort()),
          PGDATABASE: container.getDatabase(),
          PGUSER: container.getUsername(),
          PGPASSWORD: container.getPassword(),
        },
        query,
      };
    } finally {
      await container.stop();
    }
  },
});
