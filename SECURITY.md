# Security policy

## Reporting a vulnerability

Use **GitHub's private vulnerability reporting**: on the affected repository, open
the **Security** tab and click **Report a vulnerability**. It is private, it
reaches the maintainer directly, and it leaves a thread where a fix can be
discussed.

Do not open a public issue, and do not post details on social media before a fix
is released.

## What to expect

- An acknowledgement within **72 hours**.
- An assessment within **7 days**: whether it is a vulnerability, what it affects,
  and roughly when a fix lands.
- A patch release for anything exploitable, and a CVE requested when the impact
  warrants one.

There is no bug bounty. This is a small project; credit is given in the release
notes unless you ask otherwise.

## Scope

In scope:

- `wispr/core` — request handling, the map and its verification, session, CSRF,
  validation, authentication and TOTP, the console, the MCP server, the renderer
  for errors.
- `wispr/database` — the query builder, identifier quoting, the schema builder,
  the migrator, the ID generators.

Out of scope:

- Applications built with the framework, and packages published by others.
- Anything that requires an already-compromised host or an attacker who can edit
  the deployed code.
- Denial of service through sheer volume, unless a single request is enough.

## Supported versions

Pre-alpha: only the latest tag receives security fixes. `0.1.x` is the only line
that exists, and it will be superseded rather than patched once `0.2` is out.
