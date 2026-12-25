# Groups

Players share brackets in groups. Anyone signed in can see a group's name and join it; only members see who is in it.

## Sub-features

- Create a group and become its first member.
- Join a group, or add a player by member number.
- Hide the roster from people outside the group.

## How to get to it (user POV)

**My groups** in the top menu, then **New group**. `/groups/all` lists every group. A group's page has **Join group** for outsiders and **Add member** for members.

## Driving it with Playwright CLI

Preconditions: signed in as player 1 (steps 3 or 4 of [Sign-in](sign-in.md)).

1. Create a group whose name contains markup. Expect the literal name as the heading, `1 member`, and group 2 with only player 1.

   ```sh
   quiet goto "$URL/groups/new"; quiet fill "getByLabel('Group name')" "<b>Crew</b> & co"
   quiet click "getByRole('button', { name: 'Create group' })"; says h1; says '.detail-card h2'
   crew() { sql "SELECT group_id, user_id FROM user_groups ORDER BY 1, 2"; }; crew
   ```

2. Open the group you are not in. Expect **Count me in** and no member list.

   ```sh
   quiet goto "$URL/groups/1"; says main; pw --raw eval "document.querySelectorAll('.member-list').length"
   ```

3. Add players 2, 3 and 99 to your group. Expect `Member added to the group.`, then `Unable to add that member.` twice: player 3 has no shared account and 99 does not exist. The rows are `2|1` and `2|2`.

   ```sh
   for id in 2 3 99; do quiet goto "$URL/groups/2"; quiet fill "getByLabel('Member number')" $id; quiet click "getByRole('button', { name: 'Add member' })"; says '.flash'; done; crew
   pw screenshot --filename=group.png > /dev/null
   ```
