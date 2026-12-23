import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { test } from "./fixtures.ts";

// PHPUnit skips this test without PostgreSQL. Here a skip is a failure.
test("concurrent saves replace picks one at a time on PostgreSQL", ({ services }) => {
  const { status, stdout, stderr } = spawnSync(
    "php",
    [
      "vendor/bin/phpunit",
      "--no-logging",
      "--fail-on-skipped",
      "test/unit/app/Models/BracketConcurrencyTest.test.php",
    ],
    { encoding: "utf8", env: { PATH: process.env["PATH"], ...services.postgres.libpq } },
  );

  assert.equal(status, 0, stdout + stderr);
});
