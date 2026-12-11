# OmniBill audit findings

Plan: [PLAN.md](PLAN.md). Severity: **Blocker** stops install/boot/migrate/tests, **High** wrong behaviour or security, **Medium** drift or missing coverage, **Low** cleanup.
Audited commit: `main` @ `d6b52e6`. Environment: PHP 8.4.28 CLI, PostgreSQL 15 (`postgres:15-alpine`), Node 22.

---

## A0. Baseline

Facts (from `git log` and the GitHub Actions API):

- 55 commits, all dated 2026-07-24 (first `8d83d03`, last `d6b52e6`). No other branches on the remote besides `main`.
- 16 CI runs recorded, all `push` to `main`: 6 success, 10 failure. The last run (`d6b52e6`) succeeded; the 6 runs before it failed. Job logs have expired (API returns no steps or log), so earlier failure reasons cannot be read.

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A0.1 | Medium | CI only runs on `push`/`pull_request` to `main`, so feature branches are never checked before they land. All 55 commits went straight to `main`, and 10 of 16 CI runs failed on `main`. | `.github/workflows/ci.yml:3-7`; Actions run list |

## A1. Install

Commands: `composer validate`, `composer install` (PHP 8.4.28), `composer audit`, `npm install --ignore-scripts`, `npm run build`.

- `composer install` succeeds on PHP 8.4 with the committed lock (108 packages). Every direct requirement in `composer.json` is present in `composer.lock` at a matching version.

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A1.1 | Medium | `composer.lock` is out of sync with `composer.json`. `composer validate` prints: "The lock file is not up to date with the latest changes in composer.json". Versions still resolve, so install works, but the lock's content hash (`3147cc13…`) no longer matches. | `composer validate` output |
| F-A1.2 | High | `composer audit` reports 78 advisories in the locked versions: 2 critical, 14 high, 51 medium, 11 low. Most relevant: `laravel/framework` v13.21.1 is inside CVE-2026-114509 "Token-based API guard Auth Bypass" (critical, fixed in 13.27.0), CVE-2026-142612 "DoS via crafted JSON request body" (high, fixed 13.38.0), CVE-2026-142610 numeric validation DoS (high, fixed 13.44.1), CVE-2026-142650 "SQL Injection in PostgreSQL Query Grammar" (medium); `predis/predis` v3.5.1 is inside PKSA-f9j7-4qg7-xnh7 Redis command injection on cluster/replication connections (critical, `<=3.6.0`); `guzzlehttp/guzzle`, `league/commonmark`, `symfony/*` carry several high ones. Whether CVE-2026-114509 is exploitable here depends on the guard in use: `config/auth.php:42` uses the `session` driver and the API uses Sanctum, not the `token` driver, so likely not directly, but the framework still needs updating. | `composer audit --format=json` |
| F-A1.3 | Low | No `package-lock.json` is committed, so frontend installs are not reproducible. `.gitignore` does not exclude it; it was simply never added. | `ls package-lock.json`; `.gitignore` |
| F-A1.4 | Low | `npm run build` downloads fonts from `fonts.bunny.net` at build time (`laravel-vite-plugin/fonts`), so a build fails with no internet. In this audit environment it failed with `getaddrinfo ENOTFOUND fonts.bunny.net`; that host is blocked here, so this is an environment limit, not proof of a repo bug. The frontend is only the default `welcome.blade.php`, so this does not affect the API. | `vite.config.js:3,10-14`; `npm run build` output |
