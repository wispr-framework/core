# Versioning

Wispr follows [Semantic Versioning 2.0.0](https://semver.org/). Every package is
tagged `vMAJOR.MINOR.PATCH`, with pre-releases written `-alpha.N`, `-beta.N` and
`-rc.N`.

## What `0.x` means

Between now and 1.0, the API moves. **A minor version may break your code.** That
is the definition of alpha, said out loud instead of buried: pin what you install.

```json
"wispr/core": "0.1.*"
```

There is no deprecation dance before 1.0 — a break is announced in `CHANGELOG.md`
with the one line needed to migrate. What 0.x does promise:

- no break inside a patch (`0.1.2` → `0.1.3` is always safe),
- every published version installs,
- a security fix for the current minor.

## What `1.0` will promise

`1.0` freezes a surface. It is this list, and nothing else:

| Frozen at 1.0 | Where it lives |
|---|---|
| Public classes, interfaces, enums and their public methods | `src/`, documented in `docs/content/reference/` |
| The map format | `app.map.php`, with an explicit `version` field |
| Error codes | `E_*` — code that matches on them must keep working |
| CLI commands, flags and exit codes | `bin/wispr` |
| MCP tool names and their input schema | `describe --json`, `wispr mcp` |
| Package names and the PHP floor | `composer.json` |

Everything else is internal, including undocumented methods, protected members,
the compiler's output beyond the map format, and the HTML and CSS of the
documentation site. Internal code can change in a patch release; the table above
cannot change without a major.

## The rules after 1.0

- **Adding** a documented method, an error code, a CLI flag: minor.
- **Fixing** behaviour to match the documentation: patch. Changing documented
  behaviour that someone may rely on is not a fix, it is a minor at best.
- **Breaking** the table above: major, and never in a minor.
- **Deprecating** is a two-step ritual. In a minor: a runtime deprecation notice,
  a note in the documentation, an entry in `CHANGELOG.md`. Removal: no earlier
  than the next major, and never less than six months after the notice.
- **Raising the PHP floor** is a minor, announced as `requires PHP 8.7` in the
  release notes. **Supporting** a new PHP version is a patch.
- **Renaming or removing an error code** is a major; adding one is a minor.

## Support window

| Version | Gets |
|---|---|
| Latest minor | bug fixes, security fixes |
| Previous minor | security fixes, for 12 months after the next minor ships |
| Older | nothing, but the tags stay |

Before 1.0 there is one supported line at a time: the latest `0.x` minor.

## Packages

`wispr/database`, `wispr/testing`, `wispr/mail` and `wispr/queue` version
independently under the same policy. Each one declares the core constraint it
needs; a package release that requires newer core code bumps its own minor and
says which core version it needs in the release notes.

## A release is not a push

A tag ships only when all of this is true:

1. CI is green on the tag's commit, including the driver suites when a database is
   involved.
2. PHPStan level 8 is clean over the kernel and every package.
3. A page exists in `docs/content/reference/` for what changed.
4. `CHANGELOG.md` says *why*, in a sentence a user can act on — not
   "various fixes".

## When 1.0

Six conditions, all required. The first five are ours to meet; the last one is a
fact about the world:

1. Every item in the frozen surface above is documented, and none of it changed
   for two consecutive minors.
2. The deprecation ritual has been used at least once — a process nobody has
   exercised is a process that does not work.
3. Each package lives in its own repository, with its own CI and tests.
4. No known crash-level defect; every open issue is either fixed or placed in a
   milestone.
5. A migration guide exists for the last `0.x` line.
6. **At least one application in production that I did not write.** Until someone
   else ships on it, "stable" is a claim about my own habits.

## What is deliberately not promised

- A release schedule. Versions ship when they are ready, not on a calendar.
- Long-term support beyond the table above.
- That a major arrives. If 1.x never needs to break, there is no 2.0.
