---
name: verify
description: Verify Better Bracket by running the app on PHP 8.5 and PostgreSQL in Docker, then driving sign-in, groups, picks and the pick deadline in a headless browser. Use before shipping a change to app/, public/ or a migration; skip for docs-only or test-only changes.
---

# Verify better-bracket

`composer check` covers the suites. This drives the site a player uses, with the repository's offline sign-in (`test/e2e/app.php`). It needs Docker, Node 26, `openssl`, `lsof` and Google Chrome, and no secrets. Do not use `pnpm dev` here: it reads your `.env`. PHP runs in a container, so the app takes a free loopback port instead of a Portless name.

## Launch

Run every block from the repository root, in one shell (zsh or bash). Each run has its own containers, port, empty database and browser, so runs can share a machine. The app shares the database container's network, so that container holds the port. The source is mounted read-only: an edit shows on the next request, and the app writes nothing into the checkout.

```sh
setup() {
  RUN= EVIDENCE= RUN_KEY=
  RUN=$(mktemp -d) && [ -n "$RUN" ] && RUN=$(cd "$RUN" && pwd -P) || return 1
  EVIDENCE=${VERIFY_EVIDENCE:-$(mktemp -d)} && [ -n "$EVIDENCE" ] && [ ! -L "$EVIDENCE" ] &&
    mkdir -p "$EVIDENCE" && EVIDENCE=$(cd "$EVIDENCE" && pwd -P) || return 1
  case "$EVIDENCE/" in "$RUN/"*|"$(pwd -P)/"*) return 1;; esac
  RUN_KEY=$(openssl rand -hex 16) && [ -n "$RUN_KEY" ] && mkdir "$RUN/home"
}
stamp() { printf '%s\n' "$RUN_KEY" "$$" "$PWD" "$RUN" "$EVIDENCE" "$ID" "$PORT" "$MOUNT"; }
valid() {
  [ -n "$RUN_KEY" ] && [ -d "$RUN" ] && [ -d "$EVIDENCE" ] &&
    [ "$(cd "$RUN" && pwd -P)" = "$RUN" ] && [ "$(cd "$EVIDENCE" && pwd -P)" = "$EVIDENCE" ] &&
    [ -f "$RUN/.verify-run" ] && [ ! -L "$RUN/.verify-run" ] && stamp | cmp -s - "$RUN/.verify-run"
}
free_ports() {
  node -e 'for (const port of process.argv.slice(1)) {
    const s=require("net").createServer().listen(+port,"127.0.0.1",()=>s.close())
  }' "$@"
}
resources() {
  local name cid remaining
  inventory || return 1
  remaining=$CONTAINERS
  for name in app seed db; do
    [ ! -L "$RUN/$name" ] || return 1
    [ -e "$RUN/$name" ] || continue
    cid=$(cat "$RUN/$name") && [ -n "$cid" ] && owned_id container "$ID-$name" "$cid" &&
      grep -Fxq "$cid" <<< "$remaining" || return 1
    remaining=$(sed "/^$cid$/d" <<< "$remaining") || return 1
  done
  [ -z "$remaining" ] || return 1
  [ ! -L "$RUN/image" ] || return 1
  if [ -e "$RUN/image" ]; then
    [ -n "$IMAGE" ] && [ "$(cat "$RUN/image")" = "$IMAGE" ] && owned_id image "$ID" "$IMAGE"
  else [ -z "$IMAGE" ]; fi
}
prepare() {
  setup && mkdir "$RUN/session" && PG=$(openssl rand -hex 16) || return 1
  ID=bb-verify-$RUN_KEY MOUNT=$PWD
  PORT=$(node -e 'const s=require("net").createServer().listen(0,"127.0.0.1",()=>{console.log(s.address().port);s.close()})') &&
    [ -n "$PORT" ] && URL=http://127.0.0.1:$PORT && stamp > "$RUN/.verify-run"
}
inventory() {
  local kind listing
  valid || return 1
  for kind in container image; do
    listing=$(docker "$kind" ls -a --no-trunc --filter "label=verify=$RUN_KEY" --format 'table {{.ID}}') || return 1
    case "$kind:$listing" in
      "container:CONTAINER ID"*) CONTAINERS=$(sed 1d <<< "$listing");;
      "image:IMAGE ID"*) IMAGE=$(sed 1d <<< "$listing");;
      *) return 1;;
    esac
  done
}
owned_id() {
  local result
  result=$(docker "$1" inspect -f '{{.Id}} {{index .Config.Labels "verify"}}' "$2") &&
    [ "$result" = "$3 $RUN_KEY" ]
}
loopback() { local out; out=$(lsof -nP -iTCP:"$PORT" -sTCP:LISTEN -Fn) && [ "$(grep '^n' <<< "$out" | sort -u)" = "n127.0.0.1:$PORT" ]; }
baked() { (cd "$MOUNT" && shasum Dockerfile composer.json composer.lock); }
db() { docker exec "$ID-db" psql -h 127.0.0.1 -U postgres -v ON_ERROR_STOP=1 -qAtc "$1"; }
browser() { (cd "$EVIDENCE" && HOME="$RUN/home" npx -y @playwright/cli@0.1.27 -s="$ID" "$@"); }
ready() { valid && [ -f "$RUN/ready" ] || { echo 'refused: run doctor first' >&2; return 1; }; }
sql() { ready && db "$1"; }
until_ok() { for _ in $(seq 90); do "$@" > /dev/null 2>&1 && return 0; sleep 1; done; echo "timed out: $*" >&2; return 1; }
php85() { local lock=$1 name=$2; shift 2; docker run --label "verify=$RUN_KEY" --cidfile "$RUN/${name##*-}" --name "$name" --network "container:$ID-db" -v "$MOUNT/app":/var/www/html/app:ro -v "$MOUNT/public":/var/www/html/public:ro -v "$MOUNT/test":/var/www/html/test:ro -v "$MOUNT/db.sql":/var/www/html/db.sql:ro -v "$RUN/session":/var/www/html/writable/session --no-healthcheck -e CI_ENVIRONMENT=development -e app_baseURL="$URL/" -e BRACKET_LOCK_AT="$lock" -e database_default_hostname=127.0.0.1 -e database_default_port=5432 -e database_default_database=postgres -e database_default_username=postgres -e database_default_password="$PG" "$@"; }
start() {
  local previous
  resources || return 1
  if [ -e "$RUN/app" ]; then
    previous=$(cat "$RUN/app") && [ -n "$previous" ] && owned_id container "$ID-app" "$previous" &&
      docker rm -fv "$previous" && rm "$RUN/app" || return 1
  fi
  rm -f "$RUN/ready" && php85 "$1" "$ID-app" -d "$ID" sh -c 'composer dump-autoload --dev --quiet && exec php -S 0.0.0.0:8080 -t public test/e2e/app.php' > /dev/null && until_ok curl -sf "$URL/health/ready"
}
serve() { ready && start "$1"; }
launch() {
  baked > "$RUN/baked" && docker build -q --label "verify=$RUN_KEY" -t "$ID" . && docker image inspect -f '{{.Id}}' "$ID" > "$RUN/image" && docker pull -q postgres:18-alpine || return 1
  docker run -d --label "verify=$RUN_KEY" --cidfile "$RUN/db" --name "$ID-db" -p "127.0.0.1:$PORT:8080" -e POSTGRES_PASSWORD="$PG" postgres:18-alpine > /dev/null && until_ok db 'select 1' || return 1
  php85 '' "$ID-seed" "$ID" sh -c 'composer dump-autoload --dev --quiet && php test/e2e/app.php migrate --all && php test/e2e/app.php db:seed TournamentSeeder' || return 1
  db "INSERT INTO users(email, auth_sub) VALUES ('player@example.test','player'), ('friend@example.test','friend'), ('unmapped@example.test',NULL); INSERT INTO groups(name) VALUES ('Strangers')" && start 2099-01-01T00:00:00Z
}
prepare && launch > "$EVIDENCE/launch.log" 2>&1 < /dev/null && echo "serving $URL"
```

The seed is the tournament, player 1 (you), player 2 (`friend`), player 3 (no shared account) and group 1 (`Strangers`, without you).

## Doctor

It changes nothing in the app. It exits non-zero when any check fails, and `pw`, `sql` and `serve` refuse to run until it has passed. Run it again after every `serve` and whenever something looks wrong.

```sh
check() { local what=$1; shift; if "$@" > /dev/null 2>&1; then echo "ok    $what"; else echo "FAIL  $what"; BAD=1; fi; }
ours() { local mark=$RANDOM$RANDOM; curl -sf -o /dev/null "$URL/favicon.ico?mark=$mark" && until_ok sh -c "docker logs $ID-app 2>&1 | grep -q mark=$mark"; }
source_is() { [ "$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/www/html/app"}}{{.Source}}{{end}}{{end}}' "$ID-app")" = "$PWD/app" ]; }
unchanged() { baked | cmp - "$RUN/baked"; }
migrated() { [ "$(db 'SELECT count(*) FROM migrations')" -eq "$(find app/Database/Migrations -name '*.php' | wc -l)" ]; }
teams() { [ "$(db 'SELECT count(*) FROM teams')" = 64 ]; }
doctor() { valid && rm -f "$RUN/ready" && resources || return 1; BAD=0; check 'port answers on loopback only' loopback; check 'the port reaches this container' ours; check 'it serves this checkout' source_is; check 'Dockerfile and Composer files match the image' unchanged; check 'database is ready' curl -sf "$URL/health/ready"; check 'every migration ran' migrated; check '64 teams are loaded' teams; [ "$BAD" = 0 ] && touch "$RUN/ready"; }
pw() { ready && { [ "$1" != open ] || touch "$RUN/browser"; } && browser "$@"; }
quiet() { local out; out=$(pw "$@") || { echo "$out"; return 1; }; ! grep -A3 '^### Error' <<< "$out"; }
says() { pw --raw eval "document.querySelector('$1')?.innerText"; }
doctor && pw open "$URL/login" | head -1
```

## Drive

Follow the [feature map](features/README.md) in order. For a narrow change, drive the features it touches and their preconditions. `quiet` prints only errors, so silence is success.

## Evidence

`$EVIDENCE` holds the logs and screenshots, outside the repository. Open every screenshot. Check the saved rows with `sql` too: a page can look right when nothing was saved.

## Clean up

Use the launch shell. Match Docker’s labelled inventory to the saved IDs before closing the browser or removing anything. A failed check leaves the run for inspection.

```sh
cleanup() {
  local name cid running
  resources || return 1
  node -e '
    const run = (cmd,...args) => require("child_process").execFileSync(cmd,args,{encoding:"utf8"})
    const ids = [process.pid,process.ppid]
    const ps = run("ps","-p",ids.join(","),"-o","pid=").trim().split(/\s+/)
    const cwd = run("lsof","-a","-p",ids.join(","),"-d","cwd","-Fp").split("\n")
    if (!ids.every(id => ps.includes(String(id)) && cwd.includes("p"+id))) process.exit(1)
  ' || return 1
  if [ -e "$RUN/db" ]; then
    running=$(docker container inspect -f '{{.State.Running}}' "$ID-db") || return 1
    case "$running" in true) loopback || return 1;; false) free_ports "$PORT" || return 1;; *) return 1;; esac
  else free_ports "$PORT" || return 1; fi
  if [ -e "$RUN/app" ]; then docker logs "$ID-app" > "$EVIDENCE/app.log" 2>&1 || return 1; fi
  if [ -f "$RUN/browser" ]; then browser close && rm "$RUN/browser" || return 1; fi
  for name in app seed db; do
    [ ! -L "$RUN/$name" ] || return 1
    [ -e "$RUN/$name" ] || continue
    cid=$(cat "$RUN/$name") && owned_id container "$ID-$name" "$cid" && docker rm -fv "$cid" && rm "$RUN/$name" || return 1
  done
  if [ -n "$IMAGE" ]; then owned_id image "$ID" "$IMAGE" && docker image rm "$IMAGE" && rm "$RUN/image" || return 1; fi
  inventory && [ -z "$CONTAINERS$IMAGE" ] && free_ports "$PORT" || return 1
  valid && rm -rf "${RUN:?}" && [ -d "$EVIDENCE" ] && echo "evidence: $EVIDENCE"
}
cleanup
```

## Report

List the features driven, the values printed and the screenshot paths. Say that sign-in was the offline provider over plain HTTP. Not covered: real Sidequest sign-in, HTTPS cookies, and Apache with its `.htaccess` (`docker compose up` runs it). If launch failed, quote `launch.log`.
