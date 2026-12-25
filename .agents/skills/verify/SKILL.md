---
name: verify
description: Verify Better Bracket by running the app on PHP 8.5 and PostgreSQL in Docker, then driving sign-in, groups, picks and the pick deadline in a headless browser. Use before shipping a change to app/, public/ or a migration; skip for docs-only or test-only changes.
---

# Verify better-bracket

`composer check` covers the suites. This drives the site a player uses, with the repository's offline sign-in (`test/e2e/app.php`). It needs Docker, Node 26, `openssl`, `lsof` and Google Chrome, and no secrets. Do not use `pnpm dev` here: it reads your `.env`. PHP runs in a container, so the app takes a free loopback port instead of a Portless name.

## Launch

Run every block from the repository root, in one shell (zsh or bash). Each run has its own containers, port, empty database and browser, so runs can share a machine. The app shares the database container's network, so that container holds the port. The source is mounted read-only: an edit shows on the next request, and the app writes nothing into the checkout.

```sh
RUN=$(mktemp -d) && : > "$RUN/.verify-run" || RUN=; EVIDENCE=${VERIFY_EVIDENCE:-$(mktemp -d)}; mkdir -p "$EVIDENCE" "$RUN/home" "$RUN/session"
ID=bb-verify-$(openssl rand -hex 4); PG=$(openssl rand -hex 16); MOUNT=$PWD; PORT=
baked() { (cd "$MOUNT" && shasum Dockerfile composer.json composer.lock); }
db() { docker exec "$ID-db" psql -h 127.0.0.1 -U postgres -v ON_ERROR_STOP=1 -qAtc "$1"; }
ready() { [ -f "$RUN/ready" ] || { echo 'refused: run doctor first' >&2; return 1; }; }
sql() { ready && db "$1"; }
until_ok() { for _ in $(seq 90); do "$@" > /dev/null 2>&1 && return 0; sleep 1; done; echo "timed out: $*" >&2; return 1; }
php85() { local lock=$1 name=$2; shift 2; docker run --name "$name" --network "container:$ID-db" -v "$MOUNT/app":/var/www/html/app:ro -v "$MOUNT/public":/var/www/html/public:ro -v "$MOUNT/test":/var/www/html/test:ro -v "$MOUNT/db.sql":/var/www/html/db.sql:ro -v "$RUN/session":/var/www/html/writable/session --no-healthcheck -e CI_ENVIRONMENT=development -e app_baseURL="$URL/" -e BRACKET_LOCK_AT="$lock" -e database_default_hostname=127.0.0.1 -e database_default_port=5432 -e database_default_database=postgres -e database_default_username=postgres -e database_default_password="$PG" "$@"; }
start() { rm -f "$RUN/ready"; docker rm -f "$ID-app" > /dev/null 2>&1; php85 "$1" "$ID-app" -d "$ID" sh -c 'composer dump-autoload --dev --quiet && exec php -S 0.0.0.0:8080 -t public test/e2e/app.php' > /dev/null && until_ok curl -sf "$URL/health/ready"; }
serve() { ready && start "$1"; }
launch() {
  baked > "$RUN/baked" && docker build -q -t "$ID" . && docker pull -q postgres:18-alpine || return 1
  PORT=$(node -e 'const s=require("net").createServer().listen(0,"127.0.0.1",()=>{console.log(s.address().port);s.close()})'); URL=http://127.0.0.1:$PORT
  docker run -d --name "$ID-db" -p "127.0.0.1:$PORT:8080" -e POSTGRES_PASSWORD="$PG" postgres:18-alpine > /dev/null && until_ok db 'select 1' || return 1
  php85 '' "$ID-seed" --rm "$ID" sh -c 'composer dump-autoload --dev --quiet && php test/e2e/app.php migrate --all && php test/e2e/app.php db:seed TournamentSeeder' || return 1
  db "INSERT INTO users(email, auth_sub) VALUES ('player@example.test','player'), ('friend@example.test','friend'), ('unmapped@example.test',NULL); INSERT INTO groups(name) VALUES ('Strangers')" && start 2099-01-01T00:00:00Z
}
launch > "$EVIDENCE/launch.log" 2>&1 < /dev/null && echo "serving $URL" || { echo 'STOP: launch failed' >&2; tail -20 "$EVIDENCE/launch.log"; }
```

The seed is the tournament, player 1 (you), player 2 (`friend`), player 3 (no shared account) and group 1 (`Strangers`, without you).

## Doctor

It changes nothing in the app. It exits non-zero when any check fails, and `pw`, `sql` and `serve` refuse to run until it has passed. Run it again after every `serve` and whenever something looks wrong.

```sh
check() { local what=$1; shift; if "$@" > /dev/null 2>&1; then echo "ok    $what"; else echo "FAIL  $what"; BAD=1; fi; }
loopback() { [ "$(lsof -nP -iTCP:"$PORT" -sTCP:LISTEN -Fn | grep '^n' | sort -u)" = "n127.0.0.1:$PORT" ]; }
ours() { local mark=$RANDOM$RANDOM; curl -sf -o /dev/null "$URL/favicon.ico?mark=$mark" && until_ok sh -c "docker logs $ID-app 2>&1 | grep -q mark=$mark"; }
source_is() { [ "$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/www/html/app"}}{{.Source}}{{end}}{{end}}' "$ID-app")" = "$PWD/app" ]; }
unchanged() { baked | cmp - "$RUN/baked"; }
migrated() { [ "$(db 'SELECT count(*) FROM migrations')" -eq "$(find app/Database/Migrations -name '*.php' | wc -l)" ]; }
teams() { [ "$(db 'SELECT count(*) FROM teams')" = 64 ]; }
doctor() { BAD=0; rm -f "$RUN/ready"; check 'port answers on loopback only' loopback; check 'the port reaches this container' ours; check 'it serves this checkout' source_is; check 'Dockerfile and Composer files match the image' unchanged; check 'database is ready' curl -sf "$URL/health/ready"; check 'every migration ran' migrated; check '64 teams are loaded' teams; [ "$BAD" = 0 ] && touch "$RUN/ready"; }
pw() { ready && (cd "$EVIDENCE" && HOME="$RUN/home" npx -y @playwright/cli@0.1.27 -s="$ID" "$@"); }
quiet() { local out; out=$(pw "$@") || { echo "$out"; return 1; }; ! grep -A3 '^### Error' <<< "$out"; }
says() { pw --raw eval "document.querySelector('$1')?.innerText"; }
doctor && pw open "$URL/login" | head -1
```

## Drive

Follow the [feature map](features/README.md) in order. For a narrow change, drive the features it touches and their preconditions. `quiet` prints only errors, so silence is success.

## Evidence

`$EVIDENCE` holds the logs and screenshots, outside the repository. Open every screenshot. Check the saved rows with `sql` too: a page can look right when nothing was saved.

## Clean up

This works when the app has already died. It removes only what this run named.

```sh
cleanup() {
  docker logs "$ID-app" > "$EVIDENCE/app.log" 2>&1; touch "$RUN/ready"; pw close
  docker rm -fv "$ID-app" "$ID-seed" "$ID-db" 2> /dev/null; docker image rm "$ID" > /dev/null
  docker ps -a --filter "name=$ID" | grep "$ID" || echo 'containers gone'
}
[ -z "$ID" ] || cleanup
[ -z "$PORT" ] || lsof -nP -iTCP:"$PORT" -sTCP:LISTEN || echo "port $PORT free"
[ -f "${RUN:?}/.verify-run" ] && rm -rf "$RUN"; git status --short; ls "$EVIDENCE" && echo "evidence: $EVIDENCE"
```

## Report

List the features driven, the values printed and the screenshot paths. Say that sign-in was the offline provider over plain HTTP. Not covered: real Sidequest sign-in, HTTPS cookies, and Apache with its `.htaccess` (`docker compose up` runs it). If launch failed, quote `launch.log`.
