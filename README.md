# Better Bracket

Better Bracket is a CodeIgniter 4 tournament bracket and group manager, originally built as a CIS 4301 project. It supports accounts, groups, picks and historical game browsing. See the [roadmap](ROADMAP.md) for the proposed tournament lifecycle and scoring work. [MIT license](LICENSE).

## Invite-only sign-in

Public registration and local passwords are gone. Each player needs both a shared Sidequest account and a Better Bracket membership. An existing shared account alone grants no access. The app exchanges the authorization code using HTTP Basic. After verifying the ID token, it fetches the profile from UserInfo and rejects a different subject. The profile page shows the shared name and email for this session. Group rosters retain their local names.

1. On [Auth's operator page](https://auth.aranlucas.workers.dev/account/operator), use **Create client** for Better Bracket. Choose a confidential web client with client secret basic authentication, authorization code, PKCE S256 and scopes `openid profile email`. For local development and Compose register `https://better-bracket.localhost/api/auth/callback/sidequest`. Production requires its own HTTPS origin and confidential client. For each environment, including worktrees, register a separate client with the exact HTTPS origin followed by `/api/auth/callback/sidequest`. No production domain is known. Leave post-logout URLs blank. Sign-out ends the local session only.
2. Set `SIDEQUEST_CLIENT_ID` and `SIDEQUEST_CLIENT_SECRET` in the server environment or private local `.env`. Set `app.baseURL` to the registered origin with a trailing slash. Portless supplies its origin automatically. Compose reads `BRACKET_BASE_URL`. Use HTTPS even locally because the session cookie is Secure, HttpOnly and SameSite=Lax.
3. For every returning or new member without a shared account, run `pnpm run create-user member@example.test "Member Name"` from the shared auth checkout with `D1_ACCOUNT_ID`, `D1_DATABASE_ID` and `D1_API_TOKEN` set for that Auth instance. Omit `--admin`. Store the one-time password output securely and give it only to that member. Verify the person's identity and obtain their immutable Auth user ID (`sub`) from Auth's user record.
4. Follow the local mapping steps below. Neither names nor email addresses grant membership. Once invited, players can join groups themselves. Group members can add a player by the member number shown on that player's profile.

## Preserve accounts and invite players

Back up the database before migration. Work on a local development database with no remote connection or tunnel. Run `php spark migrate --all` to add unique, nullable `users.auth_sub` and **permanently drop password hashes**. Recovery requires the backup. Existing local IDs, profiles, groups and picks stay in place. Existing sessions require a fresh sign-in.

For a returning player, confirm their existing numeric `users.id`. For a new player only, create a local profile using their details and record the returned ID.

```sql
WITH member AS (
  INSERT INTO users(email) VALUES ('member@example.test') RETURNING id
)
INSERT INTO users_profile(user_id, first, last)
SELECT id, 'Member', 'Name' FROM member RETURNING user_id;
```

Keep a private JSON file outside the checkout, for example `[{"id":42,"sub":"shared-user-id"}]`. Verify each pair with the member. From the host, point the development database configuration at local PostgreSQL on loopback. For Compose, use a local copy of the data with a loopback connection for this step.

```sh
php spark auth:map /private/path/members.json
php spark auth:map /private/path/members.json --apply
```

The first command only validates. Missing IDs, duplicate entries and conflicting bindings block the batch. Repeating an applied mapping is safe. An unmapped row cannot sign in. These commands are for local development only. Never run them against a remote or production database.

## Run with Docker

```sh
docker compose up --build
```

Proxy https://better-bracket.localhost to http://localhost:8080 with a trusted local TLS certificate. Compose initializes PostgreSQL 18 from [db.sql](db.sql) when its data volume is empty and runs migrations before starting the app.

Changing `db.sql` does not update an existing database. To reinitialize disposable local data, stop the stack, remove its `better-bracket-db` volume and start it again. This discards all accounts, groups and picks in that volume.

## Run locally

Requires PHP 8.5.12+, Composer 2.10+, PostgreSQL, and PHP extensions `curl`, `intl`, `mbstring`, `pgsql` and `pdo_pgsql`. Use the Node.js version in [.node-version](.node-version) and the pnpm version in [package.json](package.json).

```sh
cp .env.example .env
composer install
pnpm install --frozen-lockfile
```

Create an empty PostgreSQL database and set `database.default.*` in `.env` to its connection details. Then initialize the schema and included historical tournament data:

```sh
php spark migrate --all
php spark db:seed TournamentSeeder
pnpm run dev
```

The seeder skips import when any teams already exist; it does not repair partial datasets. Portless prints the local URL, normally `https://better-bracket.localhost`; Git worktrees add a branch prefix. Its first run may ask for `sudo` to bind port 443 and trust a local certificate; the app uses the origin supplied by Portless.

## Lock tournament picks

Set `BRACKET_LOCK_AT` in the app environment to a UTC deadline such as `2030-03-20T12:00:00Z`. Until then `/bracket` shows the deadline in each viewer's timezone. At that instant all groups become read-only. Each member can see their last saved picks for each current group at `/bracket`, including partial brackets. There is no separate final submission step.

An unset or blank deadline keeps editing open. An invalid timestamp locks editing and logs an error. Removing the deadline or moving it into the future allows members to replace their saved picks again.

## Checks

```sh
pnpm exec e2e-web install chromium # once
composer check
```

Install development dependencies first and start Docker. `composer check` runs PHP syntax, PHPStan, PHPUnit, Vitest, the JavaScript linter, the format check, the browser journey and strict Composer validation. PHPUnit also requires `sqlite3` and uses an isolated in-memory database.

The browser journey (`composer test:e2e`) starts a disposable PostgreSQL container on a free port, migrates and seeds it, maps one fictional player and serves the app on another free port. It ignores `.env` and removes the container afterwards. It signs in through an offline provider that only [test/e2e/app.php](test/e2e/app.php) can select. Without Docker, run the other scripts in [composer.json](composer.json) individually.

## Deployment

Serve only `public/`; do not expose `app/`, `writable/`, or `vendor/`. Set `CI_ENVIRONMENT=production`, replace the example encryption key with a strong secret, serve over HTTPS, and install dependencies with `composer install --no-dev --optimize-autoloader`. The Compose stack uses development settings and credentials.

Use `/health/live` for process health. `/health/ready` runs a database query and returns HTTP 503 when the connection fails; it does not verify that migrations or seed data are complete.
