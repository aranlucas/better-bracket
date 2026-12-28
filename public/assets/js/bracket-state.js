(function (root) {
  "use strict";

  function teamFor(definition, picks, slot) {
    const entry = definition[slot];

    if (!entry) {
      return null;
    }

    if (!entry.feeders.length) {
      return entry.team_id;
    }

    for (const feeder of entry.feeders) {
      if (picks[feeder]) {
        return picks[feeder];
      }
    }

    return null;
  }

  function restorePicks(definition, picks) {
    const next = { ...picks };

    // Each game feeds one later slot. If both sides were saved, let the player decide.
    for (const { feeders } of Object.values(definition)) {
      const winners = feeders.filter((slot) => next[slot]);

      if (winners.length > 1) {
        for (const winner of winners) {
          delete next[winner];
        }
      }
    }

    return pruneInvalidPaths(definition, next);
  }

  function chooseWinner(definition, picks, slot) {
    const next = { ...picks };
    const entry = definition[slot];
    const team = teamFor(definition, picks, slot);

    if (!entry || !team) {
      return next;
    }

    for (const selected of Object.keys(next)) {
      const other = definition[selected];

      if (
        !other ||
        (entry.region === other.region && entry.round === other.round && entry.game === other.game)
      ) {
        delete next[selected];
      }
    }

    next[slot] = team;

    return pruneInvalidPaths(definition, next);
  }

  function pruneInvalidPaths(definition, next) {
    let changed;

    do {
      changed = false;

      for (const selected of Object.keys(next)) {
        if (!next[selected] || teamFor(definition, next, selected) !== next[selected]) {
          delete next[selected];
          changed = true;
        }
      }
    } while (changed);

    return next;
  }

  const state = { teamFor, chooseWinner, restorePicks };

  if (typeof module !== "undefined" && module.exports) {
    module.exports = state;
  } else {
    root.BracketState = state;
  }
})(typeof globalThis !== "undefined" ? globalThis : this);
