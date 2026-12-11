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

## A2. Config and env

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A2.1 | High | The Stripe webhook endpoint can never accept a webhook. The controller reads `services.stripe.webhook_secret`, but the config key is `services.stripe.webhook`. With `STRIPE_WEBHOOK_SECRET` set, the controller still gets `null` and returns 500 "Webhook secret not configured". The test passes only because it writes the wrong key into config itself. | `Modules/Webhook/Http/Controllers/StripeWebhookController.php:21`; `config/services.php:41`; `tests/Feature/Modules/Webhook/Http/Controllers/StripeWebhookControllerTest.php:20` |
| F-A2.2 | High | Invoice PDFs are written to the `s3` disk, and `.env.example` makes `s3` the default disk, but `league/flysystem-aws-s3-v3` is not a dependency. Real run: `Storage::disk("s3")->put(...)` throws `Error: Class "Aws\S3\S3Client" not found`. So `GenerateInvoicePdfJob` always fails outside tests (the test uses `Storage::fake('s3')`). | `Modules/Invoice/Infrastructure/Jobs/GenerateInvoicePdfJob.php:30`; `.env.example:37`; `composer.json` require list; `tests/Feature/Modules/Invoice/GenerateInvoicePdfJobTest.php:15` |
| F-A2.3 | High | The README's Docker setup cannot work as written. Step 3 starts the stack (`docker compose up -d`), whose `app` service runs `php artisan serve` on a bind-mounted checkout with no `vendor/`. `artisan:10` requires `vendor/autoload.php`, so the container exits, and step 4 (`docker compose exec app composer install`) has no running container to exec into. The `Dockerfile` never runs `composer install`. Not run here (Docker Hub images that need `apk` cannot be built in this environment); conclusion is from reading the files. | `README.md:123,128`; `docker-compose.yml:6,9-10`; `Dockerfile` (no `composer install`); `artisan:10` |
| F-A2.4 | Medium | In the Docker stack the app connects as `omnibill`, the `POSTGRES_USER` of the official image, which is a superuser. PostgreSQL superusers always bypass row-level security, even with `FORCE ROW LEVEL SECURITY`, so the RLS layer the README advertises is inactive in the documented dev setup. CI avoids this by demoting its role (`ci.yml:63`). | `docker-compose.yml:34`; `.env.example:27`; `.github/workflows/ci.yml:63` |
| F-A2.5 | Medium | `.env.example` sets `REDIS_CLIENT=phpredis`. With PHP lacking the `redis` extension, every artisan command fails at boot (`Class "Redis" not found`, seen in this audit). The Dockerfile installs the extension, so this only bites outside Docker; `predis/predis` is already required and works (`REDIS_CLIENT=predis` booted fine). | `.env.example:45`; `artisan about` output |
| F-A2.6 | Low | `.env.testing` is committed with a fixed `APP_KEY` and `DB_HOST=pgsql`. The key is test-only, but a committed key is easy to reuse by mistake. Its DB settings are overridden by `phpunit.xml` (SQLite in memory), so the file is mostly dead config. | `.env.testing:1-6`; `phpunit.xml:27-28` |
| F-A2.7 | Low | `APP_NAME=Laravel` in `.env.example`, so mail "from" name and backup names default to "Laravel". Docker images use floating tags (`composer:latest`, `minio/minio:latest`, `mailhog/mailhog:latest`). | `.env.example:1`; `Dockerfile:20`; `docker-compose.yml` |

## A3. Boot

Real runs with PHP 8.4, `REDIS_CLIENT=predis`, PostgreSQL 15 as a non-superuser role, `php artisan serve`:

- `artisan about`, `route:list`, `config:cache`, `route:cache` all succeed. 35 app routes under `api/v1` plus vendor routes.
- `GET /api/v1/health` returns 200 with check results.

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A3.1 | **Blocker** | Login and every token-authenticated request fail. `Token` extends Sanctum's `PersonalAccessToken` without setting `$table`, so Eloquent uses `tokens`, but the migration creates `personal_access_tokens`. Real requests: `POST /api/v1/login` with valid credentials returns 500 `relation "tokens" does not exist` on insert; `GET /api/v1/me` with any bearer token returns 500 on `select * from "tokens"`. No test logs in for real (tests use `actingAs`), so the suite stays green. | `Modules/IdentityAccess/Domain/Models/Token.php:9-12`; `app/Providers/AppServiceProvider.php:95`; `database/migrations/2026_07_23_051242_create_personal_access_tokens_table.php:14`; curl output |
| F-A3.2 | High | Unauthenticated requests get 500 instead of 401. `ApiResponseHandler` maps every non-HTTP exception to 500, and `AuthenticationException` is not an `HttpExceptionInterface`. Real request: `GET /api/v1/me` with no token returns `{"error":{"code":"internal_error","message":"Unauthenticated."}}` with status 500. Laravel converts `ModelNotFoundException` and `AuthorizationException` to HTTP exceptions before the render callback (`Handler.php:710,762-766`), so those come out as 404/403; `AuthenticationException` is not converted. | `app/Exceptions/ApiResponseHandler.php:37-47,49-64`; `bootstrap/app.php:28-34`; curl output |
| F-A3.3 | High | `POST /api/v1/users` always fails with 500 "Tenant ID is missing". `UserController` takes `CreateUser` in its constructor; Laravel builds controllers while collecting route middleware, before `TenantResolutionMiddleware` binds `CurrentTenant`, so `CreateUser` receives an empty `CurrentTenant`. Shown by the excluded test `UserControllerTest::test_tenant_admin_can_create_user` (see A5). | `Modules/IdentityAccess/Http/Controllers/UserController.php:21`; `Modules/IdentityAccess/Application/Services/CreateUser.php:16,21-24`; test output |
| F-A3.6 | High | `POST /api/v1/subscriptions` always fails with 500 "No tenant context found." Same cause as F-A3.3: `SubscriptionController` takes `CurrentTenant` in its constructor, which Laravel builds before route middleware binds the tenant. The feature test passes only because it binds `CurrentTenant` before the request. Found while fixing F-A3.3; confirmed live with a real token (500, then 201 after the fix). | `Modules/Subscription/Http/Controllers/SubscriptionController.php:24-29,41`; `tests/Feature/Modules/Subscription/SubscriptionControllerTest.php:26-28`; curl output |
| F-A3.4 | High | Tenant resolution by subdomain cannot work. The middleware returns the first host label (a slug like `acme`) as the tenant id, but `tenant_id` columns are UUIDs. Real request with `Host: acme.omnibill.test`: 500 `invalid input syntax for type uuid: "acme"`. The same happens for any non-UUID `X-Tenant-ID`. | `app/Http/Middleware/TenantResolutionMiddleware.php:44-52`; curl output |
| F-A3.5 | Low | Database error text (SQL, host, port, database name) is returned to the client when `APP_DEBUG=true`, which is the `.env.example` default. Correct in production if `APP_DEBUG=false`. | `app/Exceptions/ApiResponseHandler.php:68-73`; `.env.example:4` |

## A4. Database

Real runs on PostgreSQL 15.20 as role `app` (NOSUPERUSER, NOBYPASSRLS, owner of the database, same as CI):

- `migrate:fresh` runs all 28 migrations; `db:seed` creates 1 tenant ("Acme Corp") and 1 user `test@example.com` with role `super_admin`.
- RLS is enabled and forced on all 14 tables that have a `tenant_id` column, each with one `tenant_isolation_policy` (`pg_policies`).

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A4.1 | High | The RLS "defense in depth" can be switched off by any SQL the app runs. The policy lets a row through when the session variable `omnibill.bypass_rls` is `on`, and custom session variables can be set by any role. Real run as the non-superuser `app` role: `select count(*) from users` → 0; `SET omnibill.bypass_rls='on'` → 1. So RLS stops forgotten `WHERE` clauses, but not SQL injection or any code path that issues that `SET` (see F-A8.1 for one). Fixing this properly (separate DB role for bypass, or `SECURITY DEFINER` functions) is a design decision. | `database/migrations/2026_07_24_114843_enable_postgres_rls_on_tenant_tables.php:45-55`; `Modules/Tenant/Infrastructure/Database/PostgresRlsManager.php:41-47`; psql output |
| F-A4.2 | Medium | `migrate:rollback` then `migrate` fails: the health tables migration has no `down()`, so rollback leaves `health_check_result_history_items` and the next `migrate` stops with `SQLSTATE[42P07] relation "health_check_result_history_items" already exists`. It is the only migration without `down()`. | `database/migrations/2026_07_24_063326_create_health_tables.php:9-36`; real run |
| F-A4.3 | Medium | Three tables hold tenant data but have no `tenant_id` and no RLS: `invoice_line_items`, `subscription_items` (children of tenant tables) and `webhook_events` (raw Stripe payloads). They are protected only through the parent's scope in Eloquent; a direct query or a join that skips the parent reads every tenant's rows. | `information_schema.columns` and `pg_policies` output; migrations `2026_07_23_233223_*`, `2026_07_23_232514_*`, `2026_07_24_011133_*` |
| F-A4.4 | Low | The policy's second branch `(tenant_id IS NULL AND bypass = 'on')` is already covered by the first branch `bypass = 'on'`, so it does nothing; the comment says it "handles nullable tenant_id", which it does not change. The `down()` disables RLS but leaves `FORCE` set. | `…enable_postgres_rls_on_tenant_tables.php:44,50-52,73-74` |

## A5. Tests

Real runs:

- Default config (SQLite in memory, `phpunit.xml`): 119 tests, 118 passed, 1 skipped (`RlsIsolationTest`, needs PostgreSQL).
- CI config (PostgreSQL 15 as non-superuser, Redis): 119 tests, 119 passed, 292 assertions.

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A5.1 | High | 11 test files (19 tests) are never run. `phpunit.xml` only lists `tests/Unit` and `tests/Feature`, so `tests/Arch/*` and `tests/Modules/*` are skipped by `vendor/bin/pest` and by CI. Run directly, 6 of the 19 fail: `UserControllerTest` (real bug F-A3.3), `IdentityAccessArchTest` (uses `request()` helper), `SubscriptionArchTest` (uses `now()` helper), `CatalogServiceTest::it caches the active plans` (test is out of date: `Plan` clears the cache on save, `Plan.php:52`), and 2 errors in `BoundaryArchTest` (`toNotUse` does not exist in this Pest version). `pest --group arch` (README:148) only reaches `tests/Feature/Architecture/ArchitectureTest.php`, not these arch tests. | `phpunit.xml:7-14`; `pest tests/Arch tests/Modules` output; `README.md:148` |
| F-A5.2 | High | The suite does not test the real login flow or the real Stripe webhook config, which is why the blocker F-A3.1 and F-A2.1 pass CI. Tests authenticate with `actingAs()` and set `services.stripe.webhook_secret` by hand. | `grep -rn "login\|createToken" tests` → no hits; `StripeWebhookControllerTest.php:20` |
| F-A5.3 | Medium | A test calls the real Stripe API: `ObservabilityTest` hits `/api/v1/health`, whose `PingCheck` pings `https://api.stripe.com`. In this environment the proxy logged a refused connection to `api.stripe.com:443` during the run. Tests should not depend on the network. | `tests/Feature/ObservabilityTest.php:41-42`; `app/Providers/AppServiceProvider.php:113` |
| F-A5.4 | Medium | `RlsIsolationTest`, the only database-level isolation test, is skipped under the default config, so a local `pest` run never checks RLS. Only CI (PostgreSQL) runs it. | `tests/Feature/Architecture/RlsIsolationTest.php:15`; SQLite run |
| F-A5.5 | Low | Leftover debug and noise: `$response->dump()` in `UserControllerTest.php:38`; PHP warning "The use statement with non-compound name 'RuntimeException' has no effect" from `tests/Feature/AuditLogTest.php:7` on every run; `tests/Feature/ExampleTest.php` and `tests/Unit/ExampleTest.php` are framework stubs. | test output; files named |

## A6. Static analysis and style

Real runs: `phpstan analyse` (PHPStan 2.2.5 via Larastan 3.10, `level: 9`) → 0 errors. `pint --test` → pass. No `@phpstan-ignore` comments and no baseline file.

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A6.1 | Low | The README badge says "PHPStan Level Max", but the config is `level: 9`; PHPStan 2.x has level 10 (and `max`). Clean at 9 is still good. | `phpstan.neon:9`; `README.md:9` |
| F-A6.2 | Low | `phpstan.neon` analyses `app/` and `Modules/` only, not `database/`, `routes/` or `tests/`; `check_imports.php` in the repo root is a one-off script (lists cross-module `use` statements) that nothing runs; its output is checked in A10. | `phpstan.neon:5-7`; `check_imports.php` |

## A7. Dependency versions

Real runs: `composer outdated --direct`; Pest with `--display-deprecations` on PostgreSQL (no deprecation lines printed).

- Runtime is consistent with the target: `php: ^8.4`, Laravel 13 (`v13.21.1` locked), Pest 4 / PHPUnit 12 work on PHP 8.4.28.
- 21 direct packages are behind. 17 are semver-safe updates, including `laravel/framework` 13.21.1 → 13.46.0, `predis/predis` 3.5.1 → 3.8.0, `laravel/sanctum` 4.3.3 → 4.5.0, `laravel/pulse` 1.7.4 → 1.12.0. Majors available: `pestphp/pest` 5, `phpunit/phpunit` 13, `stripe/stripe-php` 23.

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A7.1 | High | The semver-safe updates above clear most of the advisories in F-A1.2 (the critical `laravel/framework` and `predis/predis` ones are fixed in 13.27.0 and > 3.6.0). A `composer update` within the existing constraints is needed; it also fixes F-A1.1. | `composer outdated --direct`; `composer audit` affected-version ranges |
| F-A7.2 | Low | `stripe/stripe-php` is two majors behind (21 → 23). A major bump changes API versions and needs its own change and Stripe test-mode check; not something to do blind. | `composer outdated --direct` |

## A8. Multi-tenancy isolation

How it works today: `TenantResolutionMiddleware` takes the tenant id from the first label of the host or from the `X-Tenant-ID` header, binds `CurrentTenant`, and runs `SET omnibill.current_tenant_id`. Eloquent models use the `TenantScope` global scope (fail-closed `1=0` when no tenant). PostgreSQL RLS (`ENABLE` + `FORCE`) is the second layer on 14 tables. Checked by reading the code and by live requests and a script against PostgreSQL 15 with a non-superuser role (`NOSUPERUSER NOBYPASSRLS`).

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A8.1 | High | The whole test suite runs with RLS switched off. `TestCase::setUp()` calls `bypassRls()` and turns the bypass back on after every request and job, so a missing tenant context or a broken RLS policy cannot fail a test. Only `RlsIsolationTest` checks RLS, and it is skipped on SQLite (F-A5.4). This is how F-A8.3 and F-A3.1-style problems slip through. The seeder also writes with `executeBypassed()`. | `tests/TestCase.php:32-44`; `database/seeders/DatabaseSeeder.php:21` |
| F-A8.2 | Medium | Unsafe SQL built from an unauthenticated header. `PostgresRlsManager::setTenantContext()` builds `SET omnibill.current_tenant_id = '{$tenantId}'` by string interpolation, and the value comes straight from the `X-Tenant-ID` header or the subdomain with no validation. Live: header `x'y` → 500 with a PostgreSQL syntax error; a stacked statement was only stopped by PDO's single-statement rule ("cannot insert multiple commands into a prepared statement"). Because PostgreSQL prepares the statement server-side and `SET` takes one variable, I could not turn this into a data leak; the real impact today is a 500 on any odd header, and the pattern becomes exploitable the moment someone switches to an unprepared call. Fix: validate a UUID and use `set_config(?, ?, false)` with bindings. | `Modules/Tenant/Infrastructure/Database/PostgresRlsManager.php:25-26`; `app/Http/Middleware/TenantResolutionMiddleware.php:44-58`; curl output |
| F-A8.3 | High | Stripe payment webhooks are silently lost under RLS. `ProcessInboundWebhookJob` runs with no tenant context and looks the payment up with `Payment::withoutGlobalScopes()`, which drops the Eloquent scope but not RLS, so PostgreSQL returns no row. The job then marks the event `processed_at` anyway. Script against PostgreSQL as the app role: payment created under its tenant; job run → payment found 0 times, `PaymentSucceeded` fired 0 times, event marked processed. `invoice.payment_failed` has an empty case. | `Modules/Webhook/Infrastructure/Jobs/ProcessInboundWebhookJob.php:48-50,78`; script output (A8 run) |
| F-A8.4 | Medium | The tenant id is never checked against the `tenants` table: an unknown, suspended or deleted tenant id is accepted, and a non-UUID subdomain (`acme.omnibill.test`) gives a 500 "invalid input syntax for type uuid" instead of a 404. The comment says slug lookup is "Phase 2". Cross-tenant reads are blocked today only because `User` itself is tenant-scoped (a token from tenant A sent with tenant B's header finds no user). | `app/Http/Middleware/TenantResolutionMiddleware.php:48-52`; curl output |
| F-A8.5 | Medium | `invoice_line_items`, `subscription_items` and `webhook_events` have no `tenant_id` and no RLS policy; they are protected only through their parent rows. Fine if every query goes through the parent, but nothing enforces that. | `\d` on the three tables; RLS migration table list |
| F-A8.6 | Low | `TenantConfig` is registered as an app singleton and caches settings from the first `CurrentTenant` it sees. Under Octane or a queue worker that serves several tenants it would return the first tenant's settings. Only the unused `api` rate limiter reads it today (F-A9.1). | `app/Providers/AppServiceProvider.php:54,68`; `Modules/Shared/Domain/Context/TenantConfig.php:18,71` |
| F-A8.7 | Low | The RLS `down()` migration disables RLS but does not undo `FORCE ROW LEVEL SECURITY`; harmless once RLS is off but leaves the table flag set. | `database/migrations/2026_07_24_114843_enable_postgres_rls_on_tenant_tables.php` `down()` |

Not a problem: the RLS policy itself is correct for a non-superuser role (counted 0 rows with no context, 1 row with the right tenant, live). The Docker setup connects as the `omnibill` superuser, which bypasses RLS entirely (F-A10.5).

## A9. Security basics

Checked by reading routes, controllers, form requests and policies, and by live requests against `php artisan serve` on PostgreSQL. Roles in `Modules/IdentityAccess/Domain/Enums/Role.php`: `super_admin`, `tenant_admin`, `tenant_billing_manager` ("cannot manage users"), `tenant_user` ("can view own resources").

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A9.1 | High | No rate limiting on any route, including `/login`. A limiter named `api` is defined but the `api` middleware group never applies it (`throttleApi()` is not called and no route uses `throttle:api`). Live: 70 rapid login attempts, all answered 401, none throttled. Even if applied, the limiter would key login by tenant at 1000/minute once `X-Tenant-ID` is sent, which is too loose for a password endpoint. | `bootstrap/app.php` (api group: CorrelationId, TenantResolution only); `app/Providers/AppServiceProvider.php:64-76`; `route:list -v`; curl loop |
| F-A9.2 | High | Any logged-in user of any tenant can create global catalog plans. `POST /api/v1/admin/plans` has no policy check, no role check and only `auth:sanctum`; `Plan` is not tenant-scoped, so the new plan shows up for every tenant. | `Modules/Subscription/Http/Controllers/AdminCatalogController.php:23-39`; `routes/api.php:34` |
| F-A9.3 | High | Role checks are missing on most write endpoints. Only `Customer` and `User` have policies. Any user, including `tenant_user`, can finalize invoices, issue credit notes, create, change and cancel subscriptions, change the tenant's outbound webhook URL, and read the tenant's audit log. The form requests for these return `authorize(): true`. Tenant isolation still applies; this is about roles inside a tenant. | `routes/api.php:37-61`; `Modules/Invoice/Http/Controllers/InvoiceController.php:32-39`; `Modules/Invoice/Http/Requests/StoreCreditNoteRequest.php:12-15`; `Modules/Subscription/Http/Requests/StoreSubscriptionRequest.php:11-14`; `Modules/Webhook/Http/Requests/UpdateWebhookConfigRequest.php`; `Modules/Shared/Http/Controllers/AuditLogController.php` |
| F-A9.4 | High | A tenant admin can create a `super_admin`. `StoreUserRequest` accepts any `Role` value and `UserPolicy::create` only requires `tenant_admin`. (The endpoint currently 500s because of F-A3.3, so this becomes live as soon as that is fixed.) | `Modules/IdentityAccess/Http/Requests/StoreUserRequest.php:25`; `Modules/IdentityAccess/Http/Policies/UserPolicy.php:22-25` |
| F-A9.5 | Medium | Outbound webhooks post to any URL a tenant user sets (`url` rule only), from the server, so a user can point it at internal addresses (SSRF). Not reachable today because nothing dispatches `DeliverOutboundWebhookJob` (A10), but it will be once wired. | `Modules/Webhook/Http/Requests/UpdateWebhookConfigRequest.php:22`; `DeliverOutboundWebhookJob.php:65-67` |
| F-A9.6 | Medium | Auth errors come back as 500, not 401: a request with no or a bad token gets `500 "Unauthenticated."`, because `ApiResponseHandler` maps every non-HTTP exception to 500. Monitoring will read normal client mistakes as server errors. With `APP_DEBUG=true` internal messages (SQL errors) are returned to the caller. | `app/Exceptions/ApiResponseHandler.php`; curl `/api/v1/me` |
| F-A9.7 | Medium | Sanctum tokens never expire (`expiration => null`), and Sanctum also accepts the `web` session guard. Not a bug alone, but a billing API should set an expiry. | `config/sanctum.php:40,53` |
| F-A9.8 | Low | API docs (`/docs/api`, Scramble) are public in every environment: the `viewApiDocs` gate returns `true`. | `app/Providers/AppServiceProvider.php:101-103` |
| F-A9.9 | Low | `/api/v1/health` is public and returns per-check details (DB connection name, cache driver, queue state). Fine for a load balancer if trimmed; today it shows internals to anyone. | curl `/api/v1/health` |
| F-A9.10 | Low | `.env.testing` is committed with an `APP_KEY` and DB password. They look like test-only values, but the key should be generated in CI, not stored. | `.env.testing:1,7`; added in commit 4d6031e |
| F-A9.11 | Low | Telescope and Horizon gates allow an empty e-mail list, so they are closed outside `local` (good), but nobody can open them in staging or production without a code change. | `app/Providers/TelescopeServiceProvider.php:59-63`; `app/Providers/HorizonServiceProvider.php:31-35` |

Not checked: dependency advisories are in F-A1.2; CSRF does not apply to these token-only API routes.

## A10. Docs vs code

Compared `README.md`, `ROADMAP.md` and `GEMINI.md` with what the code does. Checked with `php artisan list`, `php artisan event:list`, `route:list`, a reference count for each class (`grep -rn ClassName app Modules routes` outside its own file) and `check_imports.php`.

| ID | Sev | Finding | Evidence |
|----|-----|---------|----------|
| F-A10.1 | High | The billing workflow is built but not connected. No listener is registered for any `Modules\*` domain event, nothing writes `OutboxEvent` rows, and the two console commands (`omnibill:dispatch-outbox`, `omnibill:orchestrate-dunning`) are not registered (`artisan list` shows only `metrics:record`) or scheduled (`routes/console.php` schedules only `metrics:record`, `backup:clean`, `backup:run`). These classes have no caller in app code: `NotificationDispatcher`, `SendInvoicePaidEmailJob`, `SendPaymentFailedEmailJob`, `DeliverOutboundWebhookJob`, `GenerateInvoicePdfJob`, `EvaluateSubscriptionRenewalJob`, `PurgeDeletedTenantsJob`, `GenerateDraftInvoiceService`, `InitiatePaymentService`, `PaymentProcessor`, `AuditLogger`, `TenantLifecycleService`, `AttachPaymentMethodService`, `SetDefaultPaymentMethodService`, `FeatureFlagService`, `PricingCalculationService`, `ProrationService`, `TaxCalculationService`. So renewals, invoice generation, payment collection, dunning, e-mails, PDFs and outbound webhooks never run. README sells all of these as working. | `artisan event:list --event=Modules` (none); `artisan list`; `routes/console.php`; `bootstrap/app.php:15`; README:28-57 |
| F-A10.2 | Medium | `TenantController` (create, update, delete tenants) exists with a policy and requests but is not in `routes/api.php`, so there is no way to create a tenant except the seeder. | `Modules/Tenant/Http/Controllers/TenantController.php`; `route:list` |
| F-A10.3 | Medium | README says "Version 1.0 (Production Ready)"; `ROADMAP.md:12` still has "Implementation Started" unchecked. Given F-A3.1 (nobody can log in) and F-A10.1, neither is right. | `README.md:21`; `ROADMAP.md:12` |
| F-A10.4 | Medium | The module boundary rule in `GEMINI.md:73-78` ("Modules communicate only through Application Services / Domain Events. Never through direct model access") is broken in 19 places; for example Notification jobs load `Invoice` and `Customer` models, Payment's `InitiatePaymentService` uses `Customer` and `Invoice` models, the Webhook job uses the `Payment` model, `TenantWebhookConfigController` uses `Tenant` models. The arch tests that would catch this are not run (F-A5.1). Whether to enforce the rule or relax it is a design decision. | `php check_imports.php` output; `GEMINI.md:73-78` |
| F-A10.5 | Medium | Docker setup has gaps. The `worker` service has no `DB_HOST`/`REDIS_HOST` override (it relies on `.env`, which works only if `.env` was copied from `.env.example`); the app connects as the `omnibill` superuser, which bypasses RLS, so the "defense in depth" README promises is off in the documented setup; `.env.example` sets `FILESYSTEM_DISK=s3` against MinIO but the S3 Flysystem adapter is not installed (F-A2.2) and no bucket is created; `composer:latest` is unpinned. Package mirrors were blocked for containers in this environment, so I did not build the image; the build itself is unverified. | `docker-compose.yml`; `Dockerfile:19`; `.env.example:24,37,62` |
| F-A10.6 | Low | README says Pulse is "Accessible to Super Admins at `/pulse`". The `viewPulse` gate checks the session (`web`) user, but the app has no web login, only API tokens, so in practice nobody can open it outside `local`. | `README.md:170`; `app/Providers/AppServiceProvider.php:105-107`; `routes/web.php` |
| F-A10.7 | Low | README says backups go to S3 with retention; `config/backup.php` uses the `local` disk. | `README.md:173`; `config/backup.php:166-168,300` |
| F-A10.8 | Low | README's Scramble section is accurate on the URL, but does not mention the docs are open to anyone (F-A9.8). | `README.md:162-164` |
