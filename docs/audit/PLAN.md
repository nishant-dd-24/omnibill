# OmniBill full audit: plan

Branch: `claude/project-thread-02vsgy` (audit only, no code changes). Fixes go on a separate branch after the audit.
Baseline: `main` at `d6b52e6` (2026-07-24). Last GitHub Actions run on that commit: success.

## Rules for every step

- One commit per step. Findings go in `docs/audit/FINDINGS.md`, numbered `F-<step>.<n>`.
- Every finding cites `file:line` or the exact command and its real output. Nothing from memory or guesswork.
- Each finding gets a severity:
  - **Blocker**: stops install, boot, migrations or the test suite.
  - **High**: wrong behaviour, data leak between tenants, security hole.
  - **Medium**: drift, missing coverage, misleading docs or config.
  - **Low**: style, cleanup.
- Where something can only be checked on Nishant's machine (Docker Compose stack, MinIO, Mailhog, real Stripe keys), the finding says so instead of guessing.

## Environment used for the audit

- PHP 8.4.28 CLI built from the official `php:8.4-cli` source (pdo_pgsql, pgsql, intl, zip, bcmath, pcntl, gd, sodium).
- PostgreSQL 15 (`postgres:15-alpine`, same as CI and `docker-compose.yml`) in a local container, plus SQLite in memory (phpunit default).
- No Redis server for app runtime unless a step needs it; `predis` is in `composer.json`.
- No real Stripe keys.

## Steps

| # | Step | What is checked | How |
|---|------|-----------------|-----|
| A0 | Baseline | Branches, recent history, CI history on `main` | `git log`, GitHub Actions run list |
| A1 | Install | `composer validate`, lock in sync, install on PHP 8.4, `composer audit`, `npm install` and `npm run build` | real commands |
| A2 | Config and env | `.env.example` vs `config/*.php` keys, committed `.env.testing`, `Dockerfile`, `docker-compose.yml`, README setup steps | read and diff |
| A3 | Boot | `artisan about`, `route:list`, `config:cache`, `route:cache`, provider registration, a smoke HTTP request to `/api/v1/health` and `/api/v1/login` | real commands |
| A4 | Database | `migrate:fresh` on PostgreSQL 15 as a non-superuser without BYPASSRLS (as CI does), `migrate:rollback`, `db:seed`, RLS migration, indexes migration | real commands |
| A5 | Tests | `phpunit.xml` suites vs test directories, Pest on SQLite (default config) and on PostgreSQL (CI config), failing and skipped tests | real runs |
| A6 | Static analysis and style | `phpstan analyse` (level 9), `pint --test` | real runs |
| A7 | Dependency versions | `composer outdated --direct`, PHP 8.4 and Laravel 13 compatibility, deprecations seen in test output | real commands |
| A8 | Multi-tenancy isolation | `TenantScope`, `TenantScoped` trait use on every tenant table model, `TenantResolutionMiddleware`, RLS policies vs every table with `tenant_id`, tenant context in queued jobs, every `withoutGlobalScope` call | read code and migrations, query `pg_policies` |
| A9 | Security basics | auth and policy on every route, role checks on admin routes, Stripe webhook signature check, idempotency middleware coverage, mass assignment, secrets committed to git, debug defaults | read code, `route:list` |
| A10 | Docs vs code | README claims (Docker setup, `/api/v1/health`, `/pulse`, `/docs/api`, backups, "Production Ready"), ROADMAP status, Blueprint/SAD rules (module boundaries, outbox, immutability) vs code | read and compare |
| A11 | Summary | Findings ranked by severity, and the order to fix them | `docs/audit/SUMMARY.md` |

## After the audit

- New branch for fixes, cut from the audit branch.
- Fix order: Blocker, then High, then Medium. Small commits, one finding or a tight group per commit.
- No test is weakened, skipped or deleted to make it pass.
- Anything that needs a product or design decision is listed and asked, not decided.
- No merge to `main` without Nishant's yes.
