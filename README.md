# Better Bracket

Build a tournament bracket and follow picks with your group. Better Bracket started as a CIS 4301 project and runs on CodeIgniter 4 and PostgreSQL. [MIT license](LICENSE).

![A gold trophy between two sides of a tournament bracket on green felt.](docs/images/cover.jpg)

## Run locally

Requires PHP 8.5.12+, Composer 2.10+, PostgreSQL, and PHP extensions `curl`, `intl`, `mbstring`, `pgsql` and `pdo_pgsql`. Use the Node.js version in [.node-version](.node-version) and the pnpm version in [package.json](package.json).

```sh
cp .env.example .env          # set database.default.* to an empty PostgreSQL database
composer install
pnpm install --frozen-lockfile
php spark migrate --all
php spark db:seed TournamentSeeder
pnpm run dev
```

Portless prints the local URL, normally `https://better-bracket.localhost`; its first run may ask for `sudo`. The seeder skips import when any teams exist.

Or run `docker compose up --build` and proxy https://better-bracket.localhost to http://localhost:8080 with a trusted local certificate. Changing [db.sql](db.sql) does not update an existing database; removing the `better-bracket-db` volume reinitializes it and discards all accounts, groups and picks.

## Sign-in and members

Sign-in is invite-only: a player needs a shared Sidequest account and a mapped Better Bracket membership.

1. On [Auth's operator page](https://auth.lucasarango.space/account/operator), create a confidential web client per environment: client secret basic, authorization code, PKCE S256, scopes `openid profile email`, and callback `<exact HTTPS origin>/api/auth/callback/sidequest`. Leave post-logout URLs blank.
2. Set `SIDEQUEST_CLIENT_ID` and `SIDEQUEST_CLIENT_SECRET`, and set `app.baseURL` to that origin with a trailing slash (Compose reads `BRACKET_BASE_URL`; Portless supplies its own). HTTPS is required even locally because the session cookie is Secure.
3. For a member without a shared account, run `pnpm run create-user member@example.test "Member Name"` in the auth repo with `D1_ACCOUNT_ID`, `D1_DATABASE_ID` and `D1_API_TOKEN` set. Omit `--admin`. Give the one-time password only to that member.
4. Find the member's `users.id` (for a new player, insert `users` and `users_profile` rows first). Verify their identity and Auth user ID (`sub`), and list the pairs in a private JSON file outside the checkout: `[{"id":42,"sub":"shared-user-id"}]`. The first command only validates:

```sh
php spark auth:map /private/path/members.json
php spark auth:map /private/path/members.json --apply
```

**Back up the database before migrating an older one:** the migration permanently drops password hashes. Run `auth:map` only against a local database, never a remote or production one.

`BRACKET_LOCK_AT` (UTC, such as `2030-03-20T12:00:00Z`) makes all picks read-only at that time. Unset keeps editing open; an invalid value locks editing.

## Check and deploy

With Docker running, install Chromium once with `pnpm exec e2e-web install chromium`, then run `composer check` (PHPUnit also needs the `sqlite3` extension).

Serve only `public/`, over HTTPS. Set `CI_ENVIRONMENT=production`, replace the example encryption key, and install with `composer install --no-dev --optimize-autoloader`. The Compose stack uses development settings and credentials. `/health/live` checks the process and `/health/ready` the database connection.
