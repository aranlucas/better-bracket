# Agent guide

- Verify with `composer check` (about 20 seconds once images are pulled). It needs PHP 8.5 (the locked CodeIgniter does not run on 8.6), Docker running, and Chromium installed once with `pnpm exec e2e-web install chromium`. Not covered: the Docker image build (`pnpm run build`), real Sidequest sign-in, HTTPS cookies in a browser, and browsers other than Chromium.
- Never run `php spark auth:map` against a remote or production database.

## Conventions

- Before adding a script, try an existing tool's flags, declarative config, a maintained plugin, then a one-line package.json or composer.json script. Put assertions in PHPUnit or Vitest. A custom script needs a test there and a first comment naming the native option it couldn't use and why; quote it in the PR.
- Before hand-writing general-purpose code, use a maintained, widely adopted library, existing dependencies first. The PR says why a dependency was picked, or why a library didn't fit. Use CodeIgniter's Validation service with StrictRules, Model and Query Builder, and session service.
- Before adding a test, name the behavior, a credible mistake it catches, and an independently justified expected result. Do not reproduce implementation logic in assertions or mocks. Protect observable contracts.
- Never delete or weaken a failing test just to make the suite pass.
