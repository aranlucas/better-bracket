"use strict";

import assert from "node:assert/strict";

import { execFileSync } from "node:child_process";

import { readFileSync } from "node:fs";

import { resolve } from "node:path";

import { setImmediate } from "node:timers/promises";

import { onTestFinished, test, vi } from "vitest";

import vm from "node:vm";

import state from "@assets/js/bracket-state.js";

const root = resolve(import.meta.dirname, "../../../..");

const fixture = resolve(root, "test/fixtures/bracket.php");

const html = execFileSync(process.env.PHP_BINARY || "php", [fixture], { encoding: "utf8" });

const definitionJSON = html.match(/id="bracket-definition">(.*?)<\/script>/s)[1];

const definition = JSON.parse(definitionJSON);

const path = ["1-1-1-1", "1-2-1-1", "1-3-1-1", "1-4-1-1", "1-5-1-1", "3-5-1-1", "champion"];

function choose(slots, picks = {}) {
  return slots.reduce((result, slot) => state.chooseWinner(definition, result, slot), picks);
}

function validate(picks) {
  return JSON.parse(
    execFileSync(process.env.PHP_BINARY || "php", [fixture, "validate"], {
      input: JSON.stringify(picks),
      encoding: "utf8",
    }),
  );
}

test("rendered slots exactly match the server tournament definition", () => {
  const slots = [...html.matchAll(/data-slot="([^"]+)"/g)].map((match) => match[1]);
  assert.equal(slots.length, 127);
  assert.deepEqual(slots.toSorted(), Object.keys(definition).toSorted());
});

test("regional controls and final matchups follow the supplied bracket graph", () => {
  const alternate = execFileSync(process.env.PHP_BINARY || "php", [fixture, "alternate-layout"], {
    encoding: "utf8",
  });

  const slots = [...alternate.matchAll(/data-slot="([^"]+)"/g)].map((match) => match[1]);
  assert.equal(slots[0], "south-opening-top-seed");
  assert.equal(slots.includes("1-1-1-1"), false);

  const finals = alternate.match(/<div class="finals-grid">(.*?)<\/section>/s)?.[1];
  assert.ok(finals);

  const games = [
    ...finals.matchAll(/<div class="bracket-game(?: championship-game)?">(.*?)<\/div>/gs),
  ];

  assert.deepEqual(
    games.map(([, game]) =>
      [...game.matchAll(/data-slot="([^"]+)"[^>]*>.*?class="team-name">([^<]+)<\/span>/gs)].map(
        ([, slot, label]) => [slot, label],
      ),
    ),
    [
      [
        ["2-5-1-1", "East winner"],
        ["2-5-1-2", "Midwest winner"],
      ],
      [
        ["1-5-1-1", "South winner"],
        ["1-5-1-2", "West winner"],
      ],
      [
        ["3-5-1-2", "Finalist one"],
        ["3-5-1-1", "Finalist two"],
      ],
    ],
  );
  assert.equal(slots.at(-1), "champion");
});

test("replacing an opening winner clears selected descendants through champion", () => {
  const previous = choose([...path, "3-1-1-1"]);
  const next = choose(["1-1-1-2"], previous);
  assert.deepEqual(next, { "3-1-1-1": 33, "1-1-1-2": 16 });
  assert.equal(previous.champion, 1, "the prior state is not mutated");
  assert.equal(state.teamFor(definition, next, "1-2-1-1"), 16);
  assert.equal(state.teamFor(definition, next, "champion"), null);
  assert.equal(validate(next).length, 2);
});

test("reselecting a winner preserves its descendants", () => {
  const previous = choose(path);
  assert.deepEqual(choose(["1-1-1-1"], previous), previous);
});

test("changing a losing branch preserves the winning branch and champion", () => {
  const previous = choose([...path, "1-1-2-1"]);
  const next = choose(["1-1-2-2"], previous);
  assert.equal(next.champion, 1);
  assert.equal(next["1-1-2-2"], 9);
  assert.equal(validate(next).length, 8);
});

test("invalid and unfilled slots cannot produce a winner", () => {
  assert.deepEqual(choose(["1-4-8-1", "4-5-1-1", "champion", "1-2-1-1"]), {});
});

test("reversed selection order still clears all invalid descendants", () => {
  const previous = Object.fromEntries(Object.entries(choose(path)).toReversed());
  assert.deepEqual(choose(["1-1-1-2"], previous), { "1-1-1-2": 16 });
});

// A small DOM adapter built from the actual PHP-rendered buttons. It intentionally
// has no seed element on champion, matching the production view contract.
function browser(response, saved = {}, options = {}) {
  const result = response ?? { ok: true, message: "Picks saved." };

  const buttons = [
    ...html.matchAll(
      /<button[^>]*data-slot="([^"]+)"[^>]*data-team-id="([^"]*)"[^>]*>(.*?)<\/button>/gs,
    ),
  ].map(([, slot, teamId, content]) => {
    const seedMatch = content.match(/class="seed">(.*?)<\/span>/s);
    const name = { textContent: content.match(/class="team-name">(.*?)<\/span>/s)[1] };
    const seed = seedMatch ? { textContent: seedMatch[1] } : null;
    const classes = new Set();

    return {
      dataset: { slot, teamId },
      disabled: !teamId,
      classes,
      querySelector: (selector) => (selector === ".seed" ? seed : name),
      addEventListener(event, handler) {
        this[event] = handler;
      },
      classList: {
        toggle(value, active) {
          if (active) {
            classes.add(value);
          } else {
            classes.delete(value);
          }
        },
      },
    };
  });

  const form = {
    action: "/bracket/picks",
    dataset: { csrfToken: "synthetic-token" },
    addEventListener(event, handler) {
      this[event] = handler;
    },
  };

  const status = { textContent: "" };
  const [, dateTime, fallback] = html.match(/id="bracket-lock" datetime="([^"]+)">(.*?)<\/time>/);
  const lock = { dateTime, textContent: fallback };

  const ids = {
    "bracket-lock": options.lock === false ? null : lock,
    "bracket-form": form,
    "bracket-receipt": { hidden: true },
    "bracket-status": status,
    "bracket-definition": { textContent: definitionJSON },
    "bracket-saved": { textContent: JSON.stringify(saved) },
    "bracket-group": {
      value: "1",
      addEventListener(event, handler) {
        this[event] = handler;
      },
    },
  };

  let submitted;
  let expected;

  const context = {
    window: { BracketState: state },
    URLSearchParams,
    document: {
      querySelector: (selector) =>
        selector.startsWith("#") ? ids[selector.slice(1)] || null : null,
      querySelectorAll: (selector) =>
        selector === ".team-choice, .champion-choice" ? buttons : [],
    },
    fetch(url, request) {
      expected = JSON.parse(request.body.get("expected"));
      submitted = JSON.parse(request.body.get("picks"));

      return Promise.resolve({
        ok: result.ok,
        status: result.status,
        json: () =>
          result.html ? Promise.reject(new SyntaxError("Unexpected <")) : Promise.resolve(result),
      });
    },
  };

  vm.runInNewContext(readFileSync(resolve(root, "public/assets/js/bracket.js"), "utf8"), context);

  return {
    lock,
    status,
    form,
    selectGroup(value) {
      ids["bracket-group"].value = value;
      ids["bracket-group"].change();
    },
    expected: () => expected,
    receipt: ids["bracket-receipt"],
    button: (slot) => buttons.find((button) => button.dataset.slot === slot),
    click(slot) {
      const button = this.button(slot);

      if (!button.disabled) {
        button.click();
      }
    },
    submit() {
      form.submit({ preventDefault() {} });

      return submitted;
    },
  };
}

test("full championship selection, repeated clicks and save work with a seedless champion", () => {
  const page = browser();

  for (const [slot, entry] of Object.entries(definition)) {
    if (entry.team === 1 && slot !== "champion") {
      page.click(slot);
    }
  }

  const unconfirmed = page.submit();
  assert.equal(Object.hasOwn(unconfirmed, "champion"), false);
  assert.equal(validate(unconfirmed).length, 63);

  page.click("champion");
  page.click("champion");
  const champion = page.button("champion");
  assert.equal(champion.querySelector(".seed"), null);
  assert.equal(champion.querySelector(".team-name").textContent, "south 1");
  assert.equal(champion.disabled, false);
  assert.equal(champion.classes.has("is-selected"), true);
  assert.match(page.status.textContent, /Champion selected/);
  assert.equal(validate(page.submit()).length, 64);
});

test("browser clears stale selections, names, enabled slots and saved picks after an upset", () => {
  const page = browser();

  for (const slot of path) {
    page.click(slot);
  }

  page.click("1-1-1-2");
  assert.equal(page.button("1-2-1-1").dataset.teamId, "16");

  for (const slot of path.slice(2)) {
    assert.equal(page.button(slot).disabled, true, slot);
    assert.equal(page.button(slot).classes.has("is-selected"), false, slot);
    assert.equal(page.button(slot).dataset.teamId, "", slot);
  }

  assert.equal(
    page.button("champion").querySelector(".team-name").textContent,
    "Make it all the way",
  );
  assert.deepEqual(page.submit(), { "1-1-1-2": 16 });

  for (const slot of path.slice(1)) {
    page.click(slot);
  }

  assert.equal(page.button("champion").querySelector(".team-name").textContent, "south 16");
  assert.equal(validate(page.submit()).length, 7);
});

test("reopening and editing a group retains its confirmed path and isolates group drafts", () => {
  const saved = choose(path);
  const page = browser(undefined, { 1: saved, 2: { "1-1-1-2": 16 } });
  assert.equal(page.button("champion").ariaPressed, "true");
  assert.equal(page.button("champion").querySelector(".team-name").textContent, "south 1");
  page.click("3-1-1-1");
  page.selectGroup("2");
  assert.deepEqual(page.submit(), { "1-1-1-2": 16 });
  page.selectGroup("3");
  assert.deepEqual(page.submit(), {});
  page.selectGroup("1");
  assert.deepEqual(page.submit(), { ...saved, "3-1-1-1": 33 });
});

test("a corrected opener invalidates a saved champion without changing the conflict check", async () => {
  const stale = choose([...path, "3-1-1-1"]);
  delete stale["1-1-1-1"];
  stale["1-1-1-2"] = 16;
  const page = browser(undefined, { 1: stale });

  assert.equal(page.button("1-2-1-1").dataset.teamId, "16");
  assert.equal(page.button("champion").disabled, true);
  assert.match(page.status.textContent, /Review/);
  const repaired = page.submit();
  assert.deepEqual(repaired, { "1-1-1-2": 16, "3-1-1-1": 33 });
  assert.equal(validate(repaired).length, 2);
  assert.deepEqual(page.expected(), stale);

  await setImmediate();
  page.submit();
  assert.deepEqual(page.expected(), repaired);
});

test("switching to a group with two saved winners leaves the game undecided", () => {
  const stale = { ...choose(path), "1-1-1-2": 16, "4-5-1-1": 49 };
  const page = browser(undefined, { 2: stale });
  page.selectGroup("2");

  assert.equal(page.button("1-1-1-1").ariaPressed, "false");
  assert.equal(page.button("1-1-1-2").ariaPressed, "false");
  assert.equal(page.button("1-2-1-1").disabled, true);
  assert.equal(page.button("champion").disabled, true);
  assert.match(page.status.textContent, /Review/);
  assert.deepEqual(page.submit(), {});
  assert.deepEqual(page.expected(), stale);
});

test("picks made before choosing a group only follow the first empty group", () => {
  const page = browser();
  page.selectGroup("");
  page.click("1-1-1-2");
  page.selectGroup("2");
  assert.deepEqual(page.submit(), { "1-1-1-2": 16 });
  page.selectGroup("3");
  assert.deepEqual(page.submit(), {});
});

test("the next save checks the confirmed submission even if editing continued", async () => {
  const page = browser();
  page.click("1-1-1-1");
  page.submit();
  assert.deepEqual(page.expected(), {});
  page.click("1-1-1-2");
  await setImmediate();

  page.submit();
  assert.deepEqual(page.expected(), { "1-1-1-1": 1 });
});

test("a failed save in another group leaves the current status and both drafts intact", async () => {
  const page = browser({ ok: false, error: "Membership required." }, { 2: { "1-1-1-1": 1 } });
  page.click("1-1-1-2");
  page.submit();
  page.selectGroup("2");
  await setImmediate();

  assert.equal(page.status.textContent, "Saved picks loaded.");
  assert.equal(page.button("1-1-1-1").ariaPressed, "true");
  page.selectGroup("1");
  assert.equal(page.status.textContent, "Unsaved picks.");
  assert.equal(page.button("1-1-1-2").ariaPressed, "true");
});

test("a conflict preserves the draft and cannot silently overwrite on retry", async () => {
  const page = browser(
    { ok: false, conflict: true, error: "Reload to review newer picks." },
    { 1: { "1-1-1-1": 1 } },
  );

  page.click("1-1-1-2");
  page.submit();
  await setImmediate();

  assert.match(page.status.textContent, /Reload/);
  assert.equal(page.button("1-1-1-2").ariaPressed, "true");
  assert.deepEqual(page.submit(), { "1-1-1-2": 16 });
  assert.deepEqual(page.expected(), { "1-1-1-1": 1 });
});

test("an expired tab gets reload guidance while membership errors stay specific", async () => {
  const expired = browser({ ok: false, status: 403, html: true });
  expired.click("1-1-1-2");
  expired.submit();
  await setImmediate();

  assert.match(expired.status.textContent, /Reload/);
  assert.equal(expired.button("1-1-1-2").ariaPressed, "true");

  const removed = browser({ ok: false, status: 403, error: "Membership required." });
  removed.submit();
  await setImmediate();

  assert.equal(removed.status.textContent, "Membership required.");
});

test("a gateway error page is reported as a failed save, not a JSON parsing error", async () => {
  const page = browser({ ok: false, status: 502, html: true });
  page.click("1-1-1-2");
  page.submit();
  await setImmediate();

  assert.equal(page.status.textContent, "Picks could not be saved.");
  assert.equal(page.button("1-1-1-2").ariaPressed, "true");
});

test("a tournament lock still applies after switching groups during a save", async () => {
  const page = browser({
    ok: false,
    locked: true,
    error: "Picks are locked.",
    saved: { 2: { "1-1-1-1": 1, "3-5-1-1": 1, champion: 1 } },
  });

  page.click("1-1-1-2");
  page.submit();
  page.selectGroup("2");
  await setImmediate();

  assert.equal(page.status.textContent, "Picks are locked.");
  assert.equal(page.button("1-1-1-1").ariaPressed, "true");
  assert.equal(page.button("1-1-1-1").disabled, true);
  assert.equal(page.button("champion").dataset.teamId, "");
});

test("a rejected first save leaves no selection on the locked board", async () => {
  const page = browser({ ok: false, locked: true, error: "Picks are locked.", saved: [] });
  page.click("1-1-1-2");
  page.submit();
  await setImmediate();

  assert.equal(page.button("1-1-1-2").ariaPressed, "false");
  assert.equal(page.button("1-2-1-1").dataset.teamId, "");
  assert.equal(page.button("1-1-1-2").disabled, true);
});

test("a late save keeps the rejection visible and offers the submitted picks", async () => {
  const page = browser({
    ok: false,
    locked: true,
    error: "Picks are locked.",
    saved: { 1: { "1-1-1-1": 1 } },
  });

  page.click("1-1-1-2");
  page.submit();
  await setImmediate();

  assert.equal(page.button("1-1-1-2").ariaPressed, "false");
  assert.equal(page.button("1-1-1-1").ariaPressed, "true");
  assert.equal(page.button("1-2-1-1").dataset.teamId, "1");
  page.click("1-1-1-1");
  assert.equal(page.status.textContent, "Picks are locked.");
  assert.equal(page.form.hidden, true);
  assert.equal(page.receipt.hidden, false);
});

test("the lock deadline is shown in the viewer's timezone, including the local date", () => {
  onTestFinished(() => {
    vi.unstubAllEnvs();
  });

  // 12:00 UTC on March 20 is 08:00 the same day in New York and 01:00 the next day in Auckland.
  vi.stubEnv("TZ", "America/New_York");
  assert.match(browser().lock.textContent, /\b20\b.*\b0?8:00/);

  vi.stubEnv("TZ", "Pacific/Auckland");
  assert.match(browser().lock.textContent, /\b21\b.*\b0?1:00/);
});

test("picks still work when no lock deadline is set", () => {
  const page = browser(undefined, {}, { lock: false });
  page.click("1-1-1-2");
  assert.deepEqual(page.submit(), { "1-1-1-2": 16 });
});
