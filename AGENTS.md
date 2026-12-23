## Scripts: native first

Before adding a script file (`scripts/`, `bin/`, `tools/`, root `*.sh|*.py|*.mjs`) or a package script that runs one, take the first rung that works:

1. A flag or subcommand of a tool the repo already uses (`<tool> --help`).
2. Declarative config for that tool (`composer.json`, `app/Config/Validation.php`, `phpstan.neon.dist`, `vitest.config.mjs`, `oxfmt.config.ts`).
3. A maintained plugin for that tool.
4. A one-line package.json script or composer.json script that calls a native command.
5. A test in the existing runner (PHPUnit and Vitest), for anything that asserts.
6. A custom script, only for behavior specific to this repo. Its first comment names the native rung it couldn't use and why. It has a test in the existing runner, and the PR that adds it quotes that comment.

## Code: libraries first

Before hand-writing general-purpose code, use a well-maintained library: actively released, widely adopted, typed, and a fit for this stack. Reach for one already in the dependencies first. Write custom code for domain logic and for the glue no library covers. A PR that adds a dependency says why it was picked; a PR that hand-writes something a library covers names the library and why it didn't fit.

- Input validation → CodeIgniter's Validation service and StrictRules.
- Database access → CodeIgniter Model and Query Builder.
- Sessions and flash messages → CodeIgniter's session service.

## Tests: behavior first

- Before adding a test, state the specific behavior, a credible mistake the test catches, and an independently justified expected result.
- Prefer small, fast, reliable tests with failures that identify the broken behavior. Use integration or end-to-end tests for interactions that require real components working together.
- Do not reproduce implementation logic in assertions or mocks.
- Protect observable contracts through behavior-preserving refactors.
- Keep temporary development scaffolding separate from checks you intend to maintain.
- Never delete or weaken a failing test just to make the suite pass.

## Verify locally

- Run `composer check`. It covers everything CI checks except the Docker image build (`pnpm run build`), and takes about 20 seconds once the images are pulled.
- It needs PHP 8.5 (the locked CodeIgniter does not run on 8.6), Docker running, and Chromium installed once with `pnpm exec e2e-web install chromium`.
- `composer test:e2e` runs only the PostgreSQL and browser part. It starts and removes its own database, uses free ports and ignores `.env`.
- Not covered: real Sidequest sign-in, HTTPS cookies in a browser, and browsers other than Chromium.
