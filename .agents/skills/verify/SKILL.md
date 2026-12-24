---
name: verify
description: Verify Better Bracket by running the app on PHP 8.5 and PostgreSQL in Docker, then driving sign-in, groups, picks and the pick deadline in a headless browser. Use before shipping a change to app/, public/ or a migration; skip for docs-only or test-only changes.
---

# Verify better-bracket

`composer check` covers the suites. This drives the site a player uses, with the repository's offline sign-in (`test/e2e/app.php`). Docker supplies PHP, because the locked CodeIgniter does not run on PHP 8.6. No secrets. Run everything from the repository root in one shell.

## Launch

Port 4501 must be free, and no `bb-verify` containers may exist. The checkout is mounted, so an edit shows on the next request.

```sh
OUT=$(mktemp -d); PG=$(openssl rand -hex 16)
docker build -q -t better-bracket:verify . && docker network create bb-verify
docker run -d --name bb-verify-db --network bb-verify -e POSTGRES_PASSWORD=$PG postgres:18-alpine
php85() { docker run --network bb-verify -v "$PWD":/var/www/html -e CI_ENVIRONMENT=development -e app_baseURL=http://127.0.0.1:4501/ -e database_default_hostname=bb-verify-db -e database_default_port=5432 -e database_default_database=postgres -e database_default_username=postgres -e database_default_password=$PG "$@"; }
sql() { docker exec bb-verify-db psql -h 127.0.0.1 -U postgres -qAtc "$1"; }
serve() { docker rm -f bb-verify-app >/dev/null 2>&1; php85 -d --name bb-verify-app -p 127.0.0.1:4501:4501 -e BRACKET_LOCK_AT="$1" better-bracket:verify php -S 0.0.0.0:4501 -t public test/e2e/app.php >/dev/null; curl -s -w ' %{http_code}\n' --retry 20 --retry-delay 1 --retry-all-errors http://127.0.0.1:4501/health/ready; }
php85 --rm better-bracket:verify composer install --no-interaction --no-progress 2>&1 | tail -1
until sql 'select 1'; do sleep 1; done
php85 --rm better-bracket:verify sh -c 'php test/e2e/app.php migrate --all && php test/e2e/app.php db:seed TournamentSeeder' | tail -3
sql "INSERT INTO users(email, auth_sub) VALUES ('player@example.test','player'), ('friend@example.test','friend'), ('unmapped@example.test',NULL); INSERT INTO groups(name) VALUES ('Strangers')"
serve 2099-01-01T00:00:00Z
pw() { (cd "$OUT" && npx -y @playwright/cli@latest -s=better-bracket "$@"); }
quiet() { pw "$@" | grep -A3 '^### Error'; }
says() { pw --raw eval "document.querySelector('$1').innerText"; }
picks() { sql "SELECT string_agg(region||'-'||round||'-'||game||'-'||team||'='||team_id, ' ' ORDER BY round, team_id) FROM picks"; }
```

Ready when `/health/ready` answers `200`.

## Drive

1. Sign in, create a group, pick a winner through two rounds, save. Expect `Picks saved.`, and team 1 in rounds 1 and 2 in the database.

   ```sh
   pw open http://127.0.0.1:4501/login
   quiet click "getByRole('link', { name: 'Sign in with Sidequest' })"
   quiet goto http://127.0.0.1:4501/groups/new
   quiet fill "getByLabel('Group name')" "<b>Crew</b> & co"; quiet click "getByRole('button', { name: 'Create group' })"; says h1
   quiet goto http://127.0.0.1:4501/bracket; quiet select "#bracket-group" "2"
   quiet click '[data-slot="1-1-1-1"]'; quiet click '[data-slot="1-2-1-1"]'
   quiet click "getByRole('button', { name: 'Save picks' })"; sleep 1; says '#bracket-status'; picks
   pw screenshot --full-page --filename=bracket.png
   ```

2. Switching the opening winner must clear the round it no longer reaches. Expect one pick, team 16, still there after a reload.

   ```sh
   quiet click '[data-slot="1-1-1-2"]'; quiet click "getByRole('button', { name: 'Save picks' })"; sleep 1; picks
   quiet reload; quiet select "#bracket-group" "2"; says '#bracket-status'; says '.team-choice.is-selected'
   ```

3. Attack the save route from the signed-in page. Expect `422` (no feeder), `422` (both sides of one game), `403` (another group), `409` (stale draft), then a `403` for a missing CSRF token, with `picks` unchanged.

   ```sh
   save() { pw --raw eval "fetch('/bracket/picks', { method: 'POST', headers: { 'content-type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify($1) }).then(async (r) => { const b = await r.json(); document.querySelector('meta[name=csrf-token]').content = b.csrfHash ?? ''; return r.status + ' ' + (b.error ?? b.message) })"; }
   save '{ group_id: 2, picks: { "1-2-1-1": 1 } }'
   save '{ group_id: 2, picks: { "1-1-1-1": 1, "1-1-1-2": 16 } }'
   save '{ group_id: 1, picks: { "1-1-1-1": 1 } }'
   save '{ group_id: 2, picks: { "1-1-1-1": 1 }, expected: {} }'
   pw --raw eval "fetch('/bracket/picks', { method: 'POST' }).then((r) => r.status)"; picks
   ```

4. Members. A stranger's group hides its roster. Adding user 2 works; user 3 has no shared account and user 99 does not exist, so both are refused.

   ```sh
   quiet goto http://127.0.0.1:4501/groups/1; says main
   for id in 2 3 99; do quiet goto http://127.0.0.1:4501/groups/2; quiet fill "getByLabel('Member number')" $id; quiet click "getByRole('button', { name: 'Add member' })"; says '.flash, .alert, [role=status], [role=alert]'; done
   sql "SELECT user_id FROM user_groups WHERE group_id=2 ORDER BY 1"
   ```

5. The deadline passes while a draft is open. Expect `Picks are locked. Your changes were not saved.`, unchanged picks, and a receipt that lists only the saved winner. A malformed deadline must lock too.

   ```sh
   quiet goto http://127.0.0.1:4501/bracket; quiet select "#bracket-group" "2"; quiet click '[data-slot="1-1-2-1"]'
   serve 2020-01-01T00:00:00Z; quiet click "getByRole('button', { name: 'Save picks' })"; sleep 1; says '#bracket-status'; picks
   quiet goto http://127.0.0.1:4501/bracket; says main; pw screenshot --filename=receipt.png
   serve tomorrow; quiet reload; says h1
   ```

Real Sidequest sign-in and HTTPS cookies stay unverified: the offline provider and plain HTTP replace them. Apache is not in the path; `docker compose up` runs it.

## Clean up

```sh
pw close; docker rm -fv bb-verify-app bb-verify-db; docker network rm bb-verify; docker image rm better-bracket:verify
```

Screenshots stay in `$OUT`.

## Report

List the journeys driven, the values printed, and the screenshot paths. Say that sign-in was the offline provider. If launch failed, quote `docker logs bb-verify-app`.
