# Changelog fragments

Every code change adds one small Markdown file here, named
`YYYY-MM-DD-<slug>.md`, starting with a `- ` bullet (or a short `### Added` /
`### Fixed` block). The file names the package it concerns when it is not the
kernel:

```md
- **`wispr/qr`** — a QR Code with rounded modules and a centre logo.
```

`tools/check-scope.php` requires one of these files (or a direct `CHANGELOG.md`
change) when `src/`, `packages/*/src/` or a package `composer.json` changes.

Before a release, `php8.6 tools/release.php prepare 0.2.0-alpha` collects the
fragments into a dated `CHANGELOG.md` section and deletes them. Do not put release
notes directly here: they belong to the change that needs them.
