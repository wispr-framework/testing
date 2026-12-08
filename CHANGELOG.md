# Changelog

## 0.1.0-alpha — 2026-12-08

First published pre-release.

- `TestApp` boots an application the way a front controller does: the boot file,
  the autoload prefixes, the map (or discovery), a session and CSRF.
- `get`, `post`, `put`, `patch`, `delete` return a `TestResponse` with
  `status()`, `body()`, `json()`, `header()`, `location()` and `assertStatus()`.
- Cookies are carried between requests, so a full CSRF flow is testable: fetch a
  page, post the token back, follow the redirect.
- A query string is split from the path and parsed into `$request->query`, the
  way PHP fills `$_GET`.
- The container is cloned per request, so a service cannot answer with the
  previous request's session.

Out of scope: a browser, JavaScript, database fixtures, redirect following.
