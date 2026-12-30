# Changelog

## 0.2.1-alpha — 2026-12-30

- **`wispr/countersign`** — a sign-in destination (`next`) may be up to 4096 bytes, so a bookmarklet prefill (url, name, price, image, description) survives the login wall instead of falling back to the default page.
- **`wispr/admin`** — file fields can upload several files (`multiple`, `maxFiles`), bound size (`maxBytes`), validate bytes server-side with the `Upload::IMAGE`, `Upload::PDF` and `Upload::TEXT` profiles, and gain a progressive drag-and-drop asset (`/assets/admin-uploads.js` and `.css`, no inline script/style). The real `<input type="file">` still works without JavaScript; text-profile uploads are UTF-8 only, PDFs are read as attachments and images are still re-encoded by the application's `store()` callback.
- **`wispr/core`** — `Request::json()` reads the JSON body once, refuses a non-JSON content type (415), a body over the route's ceiling (413) and anything that is not a JSON object (400), and `Request::clientIp(int $trustedHops = 0)` reads the client address safely: `REMOTE_ADDR` by default, the right-most `X-Forwarded-For` entry only when a trusted proxy hop is configured. `fromGlobals()` lifts `CONTENT_TYPE` and `CONTENT_LENGTH` into the headers.

## 0.2.0-alpha — 2026-12-17

The workshop publishes its packages. This release gathers everything since
`0.1.0-alpha.2`: the public names of the authentication and view packages, the
Admin panel, the new small packages, and the harness that keeps documentation,
publication and changelog from drifting apart again.

### Packages and archetypes

- **New public packages:** `wispr/admin`, `wispr/affiliate`, `wispr/calendar`,
  `wispr/countersign`, `wispr/database`, `wispr/env`, `wispr/format`,
  `wispr/i18n`, `wispr/images`, `wispr/inflector`, `wispr/mail`, `wispr/oauth`,
  `wispr/palette`, `wispr/pledges`, `wispr/qr`, `wispr/quarry`, `wispr/queue`,
  `wispr/scheduler` and `wispr/testing`, plus the `wispr/app`, `wispr/api` and
  `wispr/blog` archetypes. Each has a reference page, a README and a CI workflow;
  `tools/packages.php` is the manifest.
- Package dependencies point at the `^0.2` line (`wispr/core`, `wispr/database`, `wispr/calendar`), so the first tagged `0.2.0-alpha` release resolves.
- **`wispr/countersign`** is the public name of the authentication screens package
  (sign in, sign up, verification, magic links, password reset, 2FA and account
  screens). **`wispr/quarry`** is the public name of the view layer package.
- **`wispr/qr`** gives the framework a dependency-free QR Code: a pure-PHP encoder
  and an SVG renderer with rounded modules and an optional centre logo, readable
  at error correction level H and usable on light backgrounds only.
- **`wispr/palette`** turns one seed colour into a measured day/night palette
  (WCAG contrast, OKLCH adjustments, `--accent-on-soft`) and ships a native colour
  field with no external dependency.
- **`wispr/calendar`**, **`wispr/format`**, **`wispr/i18n`**, **`wispr/inflector`**
  and **`wispr/env`** cover date grids and a styled date field, money/date/plural
  formatting, PHP-catalogue translations with a plain `?lang=` switch, heuristic
  pluralisation with declared ambiguous refusals, and `.env` reading.

### Kernel, database and Admin

- **Kernel:** the map is the contract (`wispr map --check` fails on drift);
  constructor injection, explicit error codes with a fix, escaping by default,
  CSRF before dispatch, lazy hardened sessions and an MCP surface over the map.
- **Database:** schema and migrations, bound queries, `orderBy($column, $direction,
  nullsLast: true)` / `Resource::$orderByNullsLast` so undated rows sort last
  instead of first in SQLite, public identifiers, drivers and ids tests.
- **Admin panel:** declared fields (`text`, `textarea`, `select`, `money`, `bool`,
  `date`, `file`), select options as the whitelist, search, visible-column choice,
  mandatory columns, soft delete with a trash filter, restore, bulk delete/restore
  with every row checked before the first write, `beforeDelete` refusals, server
  defaults, `listedOnly` display fields, `after` hints that receive the row,
  multipart file fields with `accept` and a `store` callback run after the column
  write, translations for every visible word, and a single-line form footer with
  Save left and Delete right.

### Authentication (Countersign)

- Hardened sign-in screens: signup/verify/reset are opt-in, Argon2id passwords,
  password policy (12–128 characters, breach lookup), rate limiting, session
  revocation (`logoutEverywhere()`), and hooks for login/password changes.
- **Magic links survive mail scanners:** `GET /magic/{token}` peeks and asks for a
  POST confirmation; only that POST consumes the link.
- **Two factors:** a password on a TOTP account opens a pending session, not an
  account; a valid code or recovery code completes it.
- **Intended destination:** a local `next` survives the login form, 2FA, magic
  link, verification and reset through the session (`_auth_next`), then lands on
  the page the reader asked for once.
- **2FA QR:** the account screen draws a QR Code with the application logo in the
  centre via `wispr/qr`.

### Documentation and release harness

- Reference pages for the new packages, and rewritten `admin.md` and
  `countersign.md` (actual routes, upload callbacks, filters, 2FA, `next`, scanner
  confirmation).
- `tools/packages.php` manifest; `tools/check-packages.php` compares manifest,
  packages on disk, docs pages, READMEs, CI workflows and `tools/publish.sh`;
  `tools/check-scope.php` requires the page of every changed package and a
  changelog trace; `tools/tests/harness.php` tests the harness itself.
- `changelog.d/` fragments and `tools/release.php check|prepare`; `tools/publish.sh
  --check` and `tools/publish-docs.sh --check` report missing or stale public
  repositories and the documentation site without pushing.
- CI runs `fetch-depth: 0`, the manifest and scope checks, the harness tests, the
  new package suites, the docs build check and static analysis.
- `tools/publish.sh` and `tools/publish-docs.sh` sync with `rsync --checksum`: a
  same-size edit made within the previous file's timestamp is no longer skipped as
  "up to date".

## 0.1.0-alpha.4 — 2026-12-09

- `Response::withHeader(string $name, string $value)` adds a header to a response,
  so a 401 can carry `WWW-Authenticate` and the browser can open its credential
  box. A line break in the name or value is refused.

## 0.1.0-alpha.3 — 2026-12-09

- A scan prefix in `boot.php` that cannot be read now throws
  `E_MAP_SCAN_UNREADABLE` (with the path and a fix) instead of an SPL
  `UnexpectedValueException` that named an internal class and no user path.
- Console output falls back to `php://output` instead of the CLI-only `STDOUT`
  and `STDERR` constants, so a console object built under FPM no longer dies of an
  undefined constant.

## 0.1.0-alpha.2 — 2026-12-09

Verifying the map moved from every request to the build.

- **Breaking within 0.x: `Kernel::fromMap()` no longer hashes the sources.** In
  the classic PHP lifecycle the fingerprint was recomputed on every request: 772 µs
  for a 200-file application, measured as a throughput collapse from 22 825 to
  2 050 requests per second. A stale map is a deployment error, and the build is
  the right place to catch it — `wispr map --check` recompiles from the attributes
  and diffs, exiting 1 on drift.
- **`WISPR_VERIFY_MAP=1`** (or `fromMap(..., verify: true)`) restores the boot-time
  check, for deployments without a pipeline and for runtimes that boot once per
  worker, where the cost is paid once instead of per request.
- **New guide:** "Deploying a Wispr application", including the front-controller
  trap — an uncaught boot failure answers 200 with a fatal error page in some
  SAPIs, so the boot must be wrapped in `try/catch (HttpError)`.
- **The guard is documented for what it is:** a check against a deployment
  mistake, not a defence against someone who can write to the source tree.
- 555 checks across 29 suites, PHPStan level 8.

## 0.1.0-alpha — 2026-12-08

First published pre-release. Everything here is new, and the version number says
what that means: no backwards-compatibility promise yet.

- **The map.** `wispr map` compiles `app.map.php` from attributes; development
  discovers at boot, production reads the committed map.
- **HTTP kernel.** Routing from the map, constructor injection, error rendering
  with a stable code and a fix, quieter 5xx in production with a log id.
- **Security by default.** CSRF enforced before dispatch, escaping on output,
  lazy sessions with hardened cookies, Argon2id and TOTP for authentication,
  request targets that cannot be network-path references.
- **Validation.** Fail-closed: an unknown rule throws instead of silently
  passing.
- **Console.** Discovered commands, `map`, `describe`, `explain`, `serve`.
- **MCP.** `wispr mcp` serves the map to an agent over stdio: describe, explain,
  map, map_check.
- 286 checks across 16 suites, PHPStan level 8.

Known gaps: no mail, queue, storage or scheduler packages; no stable API; the
documentation site is not deployed yet.
