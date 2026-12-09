# Changelog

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
