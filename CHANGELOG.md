# Changelog

## 0.1.0-alpha — 2026-12-08

First published pre-release. Everything here is new, and the version number says
what that means: no backwards-compatibility promise yet.

- **The map.** `wispr map` compiles `app.map.php` from attributes; development
  discovers at boot, production reads the committed map and verifies it with a
  SHA-256 fingerprint of the sources, refusing to start when they disagree
  (`E_MAP_STALE`, `E_MAP_MISSING`, `E_MAP_INVALID`).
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
