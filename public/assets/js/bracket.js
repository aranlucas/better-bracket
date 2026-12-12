(function () {
  "use strict";

  const form = document.querySelector("#bracket-form");

  if (!form) {
    return;
  }

  let picks = {};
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
    button.ariaPressed = "false";
    bindButton(button);
  }

  form.addEventListener("submit", function (event) {
    event.preventDefault();
    const group = document.querySelector("#bracket-group");

    if (!group || !group.value) {
      if (status) {
        status.textContent = "Choose a group before saving your picks.";
      }

      return;
    }

    const body = new URLSearchParams();
    body.set("group_id", group.value);
    body.set("picks", JSON.stringify(picks));
    body.set("csrf_token", form.dataset.csrfToken);

    if (status) {
      status.textContent = "Saving your picks…";
    }

    fetch(form.action, {
      method: "POST",
      headers: { "X-Requested-With": "XMLHttpRequest", "X-CSRF-TOKEN": form.dataset.csrfToken },
      body: body,
    })
      .then(function (response) {
        return response.json().then(function (data) {
          return { ok: response.ok, data: data };
        });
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

        if (status) {
          status.textContent = result.data.message;
        }

        return result.data;
      })
      .catch(function (error) {
        if (status) {
          status.textContent = error.message;
        }
      });
  });
})();
