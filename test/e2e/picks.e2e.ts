import { randomUUID } from "node:crypto";
import { expect } from "e2e";
import { test } from "./fixtures.ts";

// Contract: actual browser submissions must persist, rejected mutations must
// preserve data, and a corrected retry and logout must use the rotated CSRF token.
test("sign in, create a group, save and correct picks, then sign out and in", async ({
  app,
  screen,
  browser,
  services,
}) => {
  const groupName = `Audit crew ${randomUUID()}`;
  await app.open("/login");
  await screen.getByRole("link", "Sign in with Sidequest").tap();
  await expect(browser).toHaveURL("/dashboard");

  await app.open("/profile");
  await expect(screen.getByRole("heading", "Fixture Player")).toBeVisible();
  await expect(browser.locator(".profile-card .muted")).toHaveText("fixture@example.test");

  await app.open("/groups/new");
  await screen.getByLabel("Group name").fill(groupName);
  await screen.getByRole("button", "Create group").tap();
  await expect(screen.getByRole("heading", groupName)).toBeVisible();
  await expect(screen.getByRole("heading", "1 member")).toBeVisible();
  await app.open("/bracket");
  // The configured UTC deadline falls on the previous day in the browser's timezone.
  await expect(browser.locator("#bracket-lock")).toContainText("December 31, 2098");
  await screen.getByLabel("Save picks to").selectOption({ label: groupName });
  await browser.locator('[data-slot="1-1-1-1"]').tap();

  async function save(status: number) {
    const [response] = await Promise.all([
      browser.waitForResponse("**/bracket/picks"),
      screen.getByRole("button", "Save picks").tap(),
    ]);

    expect(response.status).toBe(status);
  }

  // Inspect persistence independently of the HTTP success message.
  const savedTeams = () =>
    services.postgres.query(
      "SELECT p.team_id FROM picks p JOIN users u ON u.id=p.user_id WHERE u.auth_sub='player' ORDER BY p.team_id",
    );

  await save(200);
  await expect(screen.getByRole("status")).toHaveText("Picks saved.");
  expect(await savedTeams()).toBe("1");

  await browser.route("**/bracket/picks", async (route) => {
    const body = new URLSearchParams(route.request.postData);
    body.set("picks", JSON.stringify({ "1-1-1-1": 999999 }));
    await route.continue({ postData: body.toString() });
  });
  await save(422);
  await expect(screen.getByRole("status")).toContainText("opening-round pick");
  expect(await savedTeams()).toBe("1");
  await browser.unrouteAll();
  await browser.locator('[data-slot="1-1-1-2"]').tap();
  await save(200);
  await expect(screen.getByRole("status")).toHaveText("Picks saved.");
  expect(await savedTeams()).toBe("16");

  // Preserve the public JSON contract, including controlled malformed-body errors.
  await browser.route("**/bracket/picks", async (route) => {
    const body = new URLSearchParams(route.request.postData);
    await route.continue({
      headers: { ...route.request.headers, "content-type": "application/json" },
      postData: JSON.stringify({
        group_id: body.get("group_id"),
        picks: JSON.parse(body.get("picks") ?? "null"),
      }),
    });
  });
  await save(200);
  await expect(screen.getByRole("status")).toHaveText("Picks saved.");
  await browser.unrouteAll();
  await browser.route("**/bracket/picks", async (route) => {
    await route.continue({
      headers: { ...route.request.headers, "content-type": "application/json" },
      postData: "{",
    });
  });
  await save(422);
  await expect(screen.getByRole("status")).toContainText("valid JSON");
  expect(await savedTeams()).toBe("16");
  await browser.unrouteAll();
  await save(200);
  await expect(screen.getByRole("status")).toHaveText("Picks saved.");

  // A double press must not send a second save, which the rotated CSRF token would refuse.
  await browser.locator('[data-slot="1-1-2-1"]').tap();

  const statuses = await browser.evaluate(async () => {
    const send = window.fetch;
    const sent: Promise<Response>[] = [];

    window.fetch = (...request) => {
      const response = send(...request);
      sent.push(response);

      return response;
    };

    const button = document.querySelector<HTMLButtonElement>("#bracket-form button");
    button?.focus();
    button?.click();
    button?.click();
    const responses = await Promise.all(sent);
    window.fetch = send;

    return responses.map((response) => response.status);
  });

  expect(statuses).toEqual([200]);
  await expect(screen.getByRole("status")).toHaveText("Picks saved.");
  await expect(screen.getByRole("button", "Save picks")).toBeFocused();
  expect(await savedTeams()).toBe("8\n16");

  await screen.getByRole("button", "Sign out").tap();
  await expect(browser).toHaveURL("/login");
  await screen.getByRole("link", "Sign in with Sidequest").tap();
  await expect(browser).toHaveURL("/dashboard");
});
