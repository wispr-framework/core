# Wispr

> A PHP 8.6 framework that describes itself in one file you can read.

**Documentation:** <https://wispr-framework.github.io/> — static, searchable, and
readable by an agent (`llms.txt`). **Packages:** `wispr/core` plus `admin`,
`affiliate`, `calendar`, `countersign`, `database`, `env`, `format`, `i18n`,
`images`, `inflector`, `mail`, `oauth`, `palette`, `pledges`, `qr`, `quarry`,
`queue`, `scheduler` and `testing`. **Archetypes:** `wispr/app`, `wispr/api`,
`wispr/blog`.

Wispr is a small kernel, an explicit map, and no magic at boot. The application
compiles to `app.map.php` — a PHP file you can read, diff and review — and
production refuses to start if that file no longer matches the code.

No ORM, no admin panel, no template engine in the kernel. Those are packages, or
they are your choice.

## What it looks like

```php
#[Get('/bookings/{booking}')]
public function show(Request $request, string $booking, BookingRepository $bookings): Response
```

```bash
php bin/wispr map          # compile app.map.php, commit it
php bin/wispr describe     # every route, every command, every error code
php bin/wispr explain E_MAP_STALE
php bin/wispr serve
php bin/wispr mcp          # the map, served to an agent over stdio
```

## Why another framework

- **The map is the contract.** `wispr map` writes a file that says what the app
  is: routes, handlers, injected arguments, console commands, a fingerprint of
  the sources. Tempest caches what the code says; Wispr publishes a file you can
  review before it runs.
- **Secure by default.** Escaping is the default and raw output is explicit.
  CSRF is enforced in the front controller, before any handler can forget it.
  Sessions are lazy, files are created atomically, cookies are `Secure`,
  `HttpOnly`, `SameSite=Lax`. Every failure carries a stable code and a fix.
- **Small enough to read.** About 2 500 lines of kernel, zero runtime
  dependencies, no service container to learn: constructor injection only.
- **Machine-readable first.** `describe --json`, `llms.txt`, an error catalogue,
  and an MCP server. An agent that can read the map does not have to guess.

## What is in this repository

- `src/` — the kernel: map compiler, HTTP kernel, container, session, CSRF,
  validation, auth, console, error catalogue, MCP server
- `apps/example/` — the Booking demo: routes, a Latte page, auth, a console
  command, and the test suites that gate every change
- `apps/reference/` — the reference application: the shape `wispr new` produces
- `docs/` — the documentation, built into static files with search,
  `llms.txt` and a CSP-ready `_headers`
- `AGENTS.md` — the contract for humans and agents working here

## Install

Wispr is pre-alpha and not on Packagist yet, so there is no one-line install to
give you. Two honest paths, both working today.

**See it running** (PHP 8.6 required — the boot guard refuses anything older):

```bash
git clone https://github.com/happytodev/wispr.git
cd wispr
composer install                    # Latte and PHPStan; the kernel itself has no dependency
php apps/example/bin/wispr map      # compile app.map.php and commit it
php apps/example/bin/wispr db:migrate
php apps/example/bin/wispr serve    # http://127.0.0.1:8000
```

`apps/example` is the Booking demo. `apps/reference` is the shape a new
application should copy: one feature folder, its route, its template, its
`boot.php`.

**Start your own application**:

```bash
composer create-project wispr/app my-app --stability=alpha
```

The flag lasts as long as there is no stable tag. `apps/reference/` in this
repository is the same folder, if you would rather read it first — copying it
needs no edit, its `boot.php` finds the kernel beside the repository or in
`vendor/wispr/core/`.

Every package in `packages/` has a reference page, a README, a CI workflow and a
line in `tools/publish.sh`; `tools/check-packages.php` refuses a gap. Releases are
recorded in `CHANGELOG.md` (current line: `0.2.0-alpha`); the publication state of
each package is tracked in `PUBLISHING.md`.

Check the gates yourself:

```bash
composer test                       # every kernel and package suite
composer check                      # manifest, scope rule and harness tests
composer release:check              # release gate: docs build, maps, changelog
composer analyse                    # PHPStan level 8
cd docs && php bin/docs docs:build  # the documentation site, static
```

### Changelog fragments

A change to `src/` or `packages/*/src/` leaves a fragment in `changelog.d/`
(`YYYY-MM-DD-<slug>.md`, a bullet). `php8.6 tools/release.php prepare X.Y.Z-alpha`
assembles the fragments into a dated `CHANGELOG.md` entry. `tools/check-scope.php`
runs in CI and asks for the page of every package whose source changed, plus that
changelog trace.

## Status

Pre-alpha, and honest about it: the kernel covers routing from the map,
validation, session, CSRF, auth with TOTP, console and MCP; packages cover
database, admin, countersign, mail, queue, scheduler, images, oauth, quarry,
pledges, affiliate, i18n, palette, calendar, format, inflector, env, qr and
testing. `0.2.0-alpha` is the current line. Nothing here competes with Laravel or
Symfony; Wispr aims at the case where a small, auditable surface matters more
than batteries.

## License

MIT
