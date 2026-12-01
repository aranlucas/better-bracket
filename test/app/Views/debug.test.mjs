import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import vm from "node:vm";
import { test } from "vitest";

test("error page switches diagnostic tabs and toggles argument details", () => {
  const links = ["backtrace", "server"].map((id) => ({
    getAttribute: () => `#${id}`,
    blur() {},
    addEventListener(name, handler) {
      this[name] = handler;
    },
    className: "",
  }));

  const args = { style: {} };
  const escapedArgsId = String.raw`args\.123`;
  const contents = { "#backtrace": {}, "#server": {}, [`#${escapedArgsId}`]: args };
  const window = { getComputedStyle: () => ({ display: "none" }) };
  vm.runInNewContext(
    readFileSync(new URL("../../../app/Views/errors/html/debug.js", import.meta.url), "utf8"),
    {
      window,
      CSS: {
        escape: (id) => (id === "args.123" ? escapedArgsId : id),
      },
      document: {
        querySelectorAll: () => links,
        querySelector: (selector) => contents[selector],
      },
    },
  );
  window.init();
  assert.equal(links[0].className, "active");
  assert.equal(contents["#server"].className, "content hide");
  let prevented = false;
  links[1].click({
    preventDefault() {
      prevented = true;
    },
  });
  assert.equal(prevented, true);
  assert.equal(contents["#backtrace"].className, "content hide");
  assert.equal(contents["#server"].className, "content");
  assert.equal(window.toggle("args.123"), false);
  assert.equal(args.style.display, "block");
  window.toggle("args.123");
  assert.equal(args.style.display, "none");
});
