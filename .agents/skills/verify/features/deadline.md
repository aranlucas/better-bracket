# Deadline

`BRACKET_LOCK_AT` closes picks at one moment for everyone. After it, the bracket page becomes a receipt of what was saved in time.

## Sub-features

- Show the deadline in the reader's own time zone.
- Refuse a save after the deadline, even from a page opened before it.
- Show a receipt with only the saved picks.
- Lock when the setting is malformed.

## How to get to it (user POV)

Open **Make picks**. Before the deadline the heading says when picks lock. After it, the page is titled **Submitted picks**.

## Driving it with Playwright CLI

Preconditions: signed in as player 1, with picks saved by [Picks](picks.md) and its `picks` and `save_picks` helpers. Each `serve` restarts the app with a new deadline and keeps the sessions; `doctor` must pass again before you drive.

1. Read the deadline before it passes. Expect a date in December 2098 or January 2099, depending on your time zone.

   ```sh
   quiet goto "$URL/bracket"; says '#bracket-lock'
   ```

2. Change a pick, let the deadline pass, then save. Expect `Picks are locked. Your changes were not saved.`, unchanged rows and a link to the submitted picks.

   ```sh
   picks; quiet select '#bracket-group' 2; quiet click '[data-slot="1-1-4-1"]'
   serve 2020-01-01T00:00:00Z && doctor && save_picks 'Picks are locked. Your changes were not saved.'; picks; says '#bracket-receipt'
   ```

3. Follow the link. Expect the heading `Submitted picks` and exactly the saved winners, without the pick from step 2.

   ```sh
   quiet click '#bracket-receipt'; says h1; says table; pw screenshot --filename=receipt.png > /dev/null
   ```

4. Break the setting. Expect `Submitted picks`: a deadline nobody can read must lock, not open. Then open picks again for the next feature.

   ```sh
   serve tomorrow && doctor && quiet reload; says h1
   serve 2099-01-01T00:00:00Z && doctor && quiet reload; says h1
   ```

## Gotchas

- The setting is UTC and must look like `2030-03-20T12:00:00Z`. Unset means picks never lock.
- `serve` returns only when `/health/ready` answers, so a failed restart stops the `&&` chain.
