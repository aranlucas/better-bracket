# Better Bracket features

| Feature                 | Covers                                                          |
| ----------------------- | --------------------------------------------------------------- |
| [Sign-in](sign-in.md)   | Sign in, profile, uninvited accounts, sign out                  |
| [Groups](groups.md)     | Create, list, join, add members, private rosters                |
| [Picks](picks.md)       | Build a bracket, save, change a winner, refused and stale saves |
| [Deadline](deadline.md) | The lock, the receipt, a broken deadline setting                |

## Baseline

Launch and Doctor from [SKILL.md](../SKILL.md) have passed in this shell, and `pw open` has run. Drive the files in this order: each one uses the state the one before it leaves. To drive one alone, run the commands its `Preconditions:` line names.

## Proof rules

- A message on the page is not proof. Read the row with `sql`, or reload and look again.
- A refused action must leave the rows as they were. Print them before and after.
- Never sleep for a fixed time. Wait for the text with `sees`, defined here:

```sh
sees() { pw --raw run-code "async page => { await page.locator('$1').filter({ hasText: '$2' }).first().waitFor({ timeout: 20000 }); return 'saw: $2' }"; }
```
