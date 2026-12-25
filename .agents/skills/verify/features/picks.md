# Picks

A player chooses winners round by round and saves them to one group. The browser keeps the draft; the server checks every path from its seed before it replaces the saved bracket.

## Sub-features

- Carry a winner through later rounds, and save.
- Clear later rounds when an earlier winner changes.
- Keep a separate draft for each group.
- Refuse impossible, foreign, forged and stale saves without touching the saved picks.

## How to get to it (user POV)

**Make picks** in the top menu. Choose a group under **Save picks to**, tap teams, then **Save picks**.

## Driving it with Playwright CLI

Preconditions: signed in as player 1, with group 2 from [Groups](groups.md). Buttons are found by `data-slot`, which is `region-round-game-side`, because team names repeat across rounds.

1. Pick South's first seed through two rounds and save. Expect `Picks saved.` and `1-1-1-1=1 1-2-1-1=1`.

   ```sh
   picks() { sql "SELECT string_agg(region||'-'||round||'-'||game||'-'||team||'='||team_id, ' ' ORDER BY round, team_id) FROM picks"; }
   save_picks() { quiet click "getByRole('button', { name: 'Save picks' })"; sees '#bracket-status' "$1"; }
   quiet goto "$URL/bracket"; quiet select '#bracket-group' 2
   quiet click '[data-slot="1-1-1-1"]'; quiet click '[data-slot="1-2-1-1"]'; save_picks 'Picks saved.'; picks
   pw screenshot --full-page --filename=bracket.png > /dev/null
   ```

2. Switch the opening winner. The second round must clear. Expect only `1-1-1-2=16`, and the same team selected after a reload.

   ```sh
   quiet click '[data-slot="1-1-1-2"]'; save_picks 'Picks saved.'; picks
   quiet reload; quiet select '#bracket-group' 2; says '#bracket-status'; says '.team-choice.is-selected'
   ```

3. Attack the save route from the signed-in page. Expect `422` (no earlier win), `422` (both sides of one game), `403` (not your group), `409` (stale draft), then `403` without a CSRF token. `picks` is unchanged.

   ```sh
   save() { pw --raw eval "fetch('/bracket/picks', { method: 'POST', headers: { 'content-type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify($1) }).then(async (r) => { const b = await r.json(); document.querySelector('meta[name=csrf-token]').content = b.csrfHash ?? ''; return r.status + ' ' + (b.error ?? b.message) })"; }
   save '{ group_id: 2, picks: { "1-2-1-1": 1 } }'
   save '{ group_id: 2, picks: { "1-1-1-1": 1, "1-1-1-2": 16 } }'
   save '{ group_id: 1, picks: { "1-1-1-1": 1 } }'
   save '{ group_id: 2, picks: { "1-1-1-1": 1 }, expected: {} }'
   pw --raw eval "fetch('/bracket/picks', { method: 'POST' }).then((r) => r.status)"; picks
   ```

4. Save from a second tab, then from the first. The first tab's token is old, so expect `Save refused.` there and the second tab's pick (`1-1-2-1=8`) in the database.

   ```sh
   quiet goto "$URL/bracket"; quiet select '#bracket-group' 2; quiet tab-new "$URL/bracket"; quiet select '#bracket-group' 2
   quiet click '[data-slot="1-1-2-1"]'; save_picks 'Picks saved.'; quiet tab-close
   quiet click '[data-slot="1-1-3-1"]'; save_picks 'Save refused.'; picks
   ```

5. Change the saved picks behind an open page, as another device would. Expect `Your picks changed elsewhere.` and `1-1-3-1` not saved.

   ```sh
   quiet reload; quiet select '#bracket-group' 2; sql "DELETE FROM picks WHERE region = 1 AND round = 1 AND game = 2"
   quiet click '[data-slot="1-1-3-1"]'; save_picks 'Your picks changed elsewhere.'; picks
   ```

## Gotchas

- Each save returns a new CSRF token, and all tabs of one browser share the session. Step 3 stores it in the page, so reload before you use the form again.
- `expected` is the bracket the page last saw. Leaving it out skips the stale check.
