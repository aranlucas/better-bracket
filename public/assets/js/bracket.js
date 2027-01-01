(function () {
  "use strict";

  const form = document.querySelector("#bracket-form");

  if (!form) {
    return;
  }

  const lock = document.querySelector("#bracket-lock");

  if (lock) {
    lock.textContent = new Date(lock.dateTime).toLocaleString(undefined, {
      weekday: "long",
      month: "long",
      day: "numeric",
      year: "numeric",
      hour: "numeric",
      minute: "2-digit",
      timeZoneName: "short",
    });
  }

  const group = document.querySelector("#bracket-group");
  const saved = JSON.parse(document.querySelector("#bracket-saved").textContent);
  const drafts = new Map();
  let activeGroup = group.value;
  let picks = saved[activeGroup] ?? {};
  const status = document.querySelector("#bracket-status");
  const csrfToken = document.querySelector('meta[name="csrf-token"]');

  const definitionElement = document.querySelector("#bracket-definition");

  if (!definitionElement) {
    return;
  }

  const definition = JSON.parse(definitionElement.textContent);
  const state = window.BracketState;
  const buttons = document.querySelectorAll(".team-choice, .champion-choice");
  const teams = {};
  const placeholders = {};

  for (const button of buttons) {
    placeholders[button.dataset.slot] = button.querySelector(".team-name").textContent;

    if (button.dataset.teamId) {
      const seed = button.querySelector(".seed");
      teams[button.dataset.teamId] = {
        seed: seed ? seed.textContent : "",
        name: button.querySelector(".team-name").textContent,
      };
    }
  }

  function render() {
    for (const button of buttons) {
      const slot = button.dataset.slot;
      const teamId = state.teamFor(definition, picks, slot);
      const details = teams[teamId];
      button.dataset.teamId = details ? String(teamId) : "";
      button.disabled = !details;
      const selected = !!details && picks[slot] === teamId;
      button.ariaPressed = String(selected);
      button.classList.toggle("is-selected", selected);
      const seed = button.querySelector(".seed");

      if (seed) {
        seed.textContent = details ? details.seed : "";
      }

      button.querySelector(".team-name").textContent = details ? details.name : placeholders[slot];
    }
  }

  function bindButton(button) {
    button.addEventListener("click", function () {
      if (!button.dataset.teamId) {
        return;
      }

      const slot = button.dataset.slot;
      picks = state.chooseWinner(definition, picks, slot);
      render();

      if (status) {
        status.textContent =
          slot === "champion"
            ? "Champion selected. Save your picks when ready."
            : Object.keys(picks).length +
              " selection" +
              (Object.keys(picks).length === 1 ? "" : "s") +
              " ready to save.";
      }
    });
  }

  for (const button of buttons) {
    bindButton(button);
  }

  function showGroup() {
    // Keep the server snapshot intact for the next save's conflict check.
    const confirmed = saved[activeGroup];
    let repaired = false;

    if (picks === confirmed) {
      const restored = state.restorePicks(definition, confirmed);
      repaired = Object.keys(restored).length < Object.keys(confirmed).length;

      if (repaired) {
        picks = restored;
      }
    }

    render();

    if (status) {
      if (repaired) {
        status.textContent =
          "Invalid picks were removed from this draft. Review your bracket before saving.";
      } else if (picks === confirmed) {
        status.textContent = "Saved picks loaded.";
      } else if (confirmed || Object.keys(picks).length) {
        status.textContent = "Unsaved picks.";
      } else {
        status.textContent = activeGroup
          ? "No picks saved yet."
          : "Choose a group to load your saved picks.";
      }
    }
  }

  showGroup();
  group.addEventListener("change", function () {
    drafts.set(activeGroup, picks);
    activeGroup = group.value;
    picks = drafts.get(activeGroup) ?? saved[activeGroup] ?? {};

    if (activeGroup && !drafts.has(activeGroup) && !saved[activeGroup] && drafts.has("")) {
      picks = drafts.get("");
      drafts.delete("");
    }

    showGroup();
  });

  form.addEventListener("submit", function (event) {
    event.preventDefault();

    if (!group.value) {
      if (status) {
        status.textContent = "Choose a group before saving your picks.";
      }

      return;
    }

    // Each save replaces the CSRF token, so a second one must wait for the first.
    const saveButton = event.submitter;

    if (saveButton) {
      saveButton.disabled = true;
    }

    const submittedGroup = activeGroup;
    const submittedPicks = picks;
    const body = new URLSearchParams();
    body.set("group_id", group.value);
    body.set("picks", JSON.stringify(picks));
    body.set("expected", JSON.stringify(saved[submittedGroup] ?? {}));
    body.set("csrf_token", form.dataset.csrfToken);

    if (status) {
      status.textContent = "Saving your picks…";
    }

    fetch(form.action, {
      method: "POST",
      headers: { "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": form.dataset.csrfToken },
      body: body,
    })
      .then(async function (response) {
        let data = {};

        try {
          data = await response.json();
        } catch {
          // Gateway and session errors can return HTML instead of JSON.
        }

        if (response.status === 403 && !data.error) {
          throw new Error(
            "Save refused. Reload to refresh your session and review the latest picks.",
          );
        }

        return { ok: response.ok, data: data };
      })
      .then(function (result) {
        if (result.data.csrfHash && csrfToken) {
          csrfToken.setAttribute("content", result.data.csrfHash);
        }

        if (result.data.csrfHash) {
          form.dataset.csrfToken = result.data.csrfHash;
          const tokenField = form.querySelector('input[type="hidden"]');

          if (tokenField) {
            for (const field of document.querySelectorAll('input[type="hidden"]')) {
              if (field.name === tokenField.name) {
                field.value = result.data.csrfHash;
              }
            }
          }
        }

        if (result.data.locked) {
          picks = state.restorePicks(definition, result.data.saved[activeGroup] ?? {});
          render();
          group.disabled = true;
          form.hidden = true;
          document.querySelector("#bracket-receipt").hidden = false;

          for (const button of buttons) {
            button.disabled = true;
          }
        }

        if (!result.ok || !result.data.ok) {
          throw new Error(result.data.error || "Picks could not be saved.");
        }

        saved[submittedGroup] = submittedPicks;

        if (status && !form.hidden && activeGroup === submittedGroup && picks === submittedPicks) {
          status.textContent = result.data.message;
        }

        return result.data;
      })
      .catch(function (error) {
        if (status && (activeGroup === submittedGroup || form.hidden)) {
          status.textContent = error.message;
        }
      })
      .finally(function () {
        if (saveButton) {
          saveButton.disabled = false;

          // Disabling a focused button drops keyboard focus. The player may have scrolled since.
          if (document.activeElement === document.body) {
            saveButton.focus({ preventScroll: true });
          }
        }
      });
  });
})();
