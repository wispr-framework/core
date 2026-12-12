# Tailwind archetype

Optional, and deliberately outside the core: Tailwind is a **build artifact**, not
a runtime dependency. Node is needed where the CSS is built, never where it is
served.

```sh
composer create-project wispr/app my-app --stability=alpha
cp -r archetypes/tailwind/* my-app/
cd my-app && npm install && npm run build
```

## Why it fits Wispr

- the output is one file, `public/assets/app.css`, served like any other asset;
- no PHP package, no autoload entry, nothing in `composer.json`;
- it removes inline `style="…"` from the templates, which is what forces
  `'unsafe-inline'` into a Content-Security-Policy — so the policy gets stricter,
  not looser.

## The rule that bites

Tailwind scans **source text**. A class built at runtime never appears in the
build:

```php
// invisible to the scanner: the string 'text-red-500' is never written
$class = 'text-' . $colour . '-500';

// visible: write the whole class, or a lookup table
$class = ['danger' => 'text-red-500', 'ok' => 'text-emerald-600'][$colour];
```

The same applies to anything assembled in a loop.

## Cache busting

`public/assets/app.css` must be referenced with a version that changes with the
file. Until `wispr/assets` exists, use the file's hash:

```php
$v = substr((string) hash_file('xxh128', __DIR__ . '/assets/app.css'), 0, 8);
```

## Wiring `wispr new`

This directory is the template. If `wispr new --template=tailwind` resolves
archetypes from another path in your installation, move this folder there — the
contents are what matter, not the location.
